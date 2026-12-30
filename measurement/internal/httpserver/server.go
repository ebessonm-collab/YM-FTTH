package httpserver

import (
	"encoding/json"
	"errors"
	"io"
	"log"
	"net"
	"net/http"
	"strconv"
	"strings"
	"time"

	"moov-connect/measurement/internal/config"
	"moov-connect/measurement/internal/limit"
	"moov-connect/measurement/internal/token"
)

type Server struct {
	cfg     config.Config
	limiter *limit.Limiter
	now     func() time.Time
}

func New(cfg config.Config) *Server {
	return &Server{
		cfg: cfg,
		limiter: limit.New(
			cfg.IPRatePerMinute,
			cfg.TokenRatePerMinute,
			cfg.HealthRatePerMinute,
			cfg.MaxConcurrentGlobal,
			cfg.MaxConcurrentPerToken,
		),
		now: time.Now,
	}
}

func (s *Server) Handler() http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /health", s.handleHealth)
	mux.HandleFunc("GET /config", s.handleConfig)
	mux.HandleFunc("GET /ping", s.handlePing)
	mux.HandleFunc("GET /download", s.handleDownload)
	mux.HandleFunc("POST /upload", s.handleUpload)
	return mux
}

func (s *Server) handleHealth(w http.ResponseWriter, r *http.Request) {
	if !s.limiter.AllowHealth(clientIP(r), s.now()) {
		writeError(w, http.StatusTooManyRequests, "rate_limited", "Trop de requêtes. Réessayez plus tard.")
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"status":                    "ok",
		"measurement_server_status": s.explicitStatus(),
		"service":                   "moov-connect-ai-measurement",
		"version":                   s.cfg.Version,
		"protocol":                  "http-tcp",
		"demo_mode":                 s.cfg.DemoMode,
		"notice":                    "Serveur de mesure du prototype. Ce n'est pas une mesure officielle de Moov Africa.",
	})
}

func (s *Server) handleConfig(w http.ResponseWriter, r *http.Request) {
	claims, ok := s.authorize(w, r, token.ScopeCfg)
	if !ok {
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"session_id":                claims.SID,
		"server_id":                 claims.SRV,
		"protocol":                  "http-tcp",
		"measurement_server_status": s.explicitStatus(),
		"ping_samples_recommended":  s.cfg.PingSamplesRecommended,
		"download_max_bytes":        min64(claims.MDB, s.cfg.DownloadMaxBytes),
		"upload_max_bytes":          min64(claims.MUB, s.cfg.UploadMaxBytes),
		"transfer_max_seconds":      minInt(claims.MDS, s.cfg.TransferMaxSeconds),
		"expires_at":                time.Unix(claims.EXP, 0).UTC().Format(time.RFC3339),
		"http_response_time_variation": map[string]any{
			"available": true,
			"method":    "http_response_time_mean_absolute_consecutive_difference",
			"unit":      "ms",
			"label":     "variation du temps de réponse HTTP",
			"note":      "Indicateur complémentaire issu de la variation des temps de réponse HTTP successifs. Ce n'est pas un jitter réseau au sens strict (ICMP/UDP).",
		},
		"packet_loss": map[string]any{
			"available": false,
			"reason":    "http_tcp_cannot_establish_packet_loss",
			"label":     "non disponible",
			"note":      "HTTP/TCP retransmet les segments perdus. Une perte de paquets fiable n'est pas établie par ce protocole et ne doit pas être déduite des échanges HTTP/TCP.",
		},
		"disclaimer": "Mesure de bout en bout depuis le client vers le serveur du prototype. Ce n'est pas une mesure officielle de l'opérateur.",
	})
}

func (s *Server) handlePing(w http.ResponseWriter, r *http.Request) {
	claims, ok := s.authorize(w, r, token.ScopePing)
	if !ok {
		return
	}
	seq := r.URL.Query().Get("seq")
	writeJSON(w, http.StatusOK, map[string]any{
		"seq":                       seq,
		"session_id":                claims.SID,
		"server_unix_ms":            s.now().UnixMilli(),
		"protocol":                  "http-tcp",
		"measurement_server_status": s.explicitStatus(),
	})
}

func (s *Server) handleDownload(w http.ResponseWriter, r *http.Request) {
	claims, ok := s.authorize(w, r, token.ScopeDown)
	if !ok {
		return
	}
	now := s.now()
	if err := s.limiter.BeginTransfer(claims.JTI, time.Unix(claims.EXP, 0), now); err != nil {
		writeError(w, http.StatusTooManyRequests, "concurrency_limited", "Un transfert est déjà en cours pour cette session, ou le serveur est saturé.")
		return
	}
	defer s.limiter.EndTransfer(claims.JTI)

	maxBytes := min64(claims.MDB, s.cfg.DownloadMaxBytes)
	remaining := s.limiter.RemainingDownload(claims.JTI, maxBytes)
	if remaining <= 0 {
		writeError(w, http.StatusRequestEntityTooLarge, "volume_limited", "Le volume de téléchargement autorisé pour cette session est atteint.")
		return
	}

	requested := remaining
	if raw := r.URL.Query().Get("bytes"); raw != "" {
		parsed, err := strconv.ParseInt(raw, 10, 64)
		if err != nil || parsed <= 0 {
			writeError(w, http.StatusBadRequest, "validation_failed", "Le paramètre bytes est invalide.")
			return
		}
		if parsed < requested {
			requested = parsed
		}
	}

	maxDuration := time.Duration(minInt(claims.MDS, s.cfg.TransferMaxSeconds)) * time.Second
	deadline := now.Add(maxDuration)

	w.Header().Set("Content-Type", "application/octet-stream")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("X-Measurement-Session", claims.SID)
	w.Header().Set("X-Measurement-Server-Status", s.explicitStatus())
	w.Header().Set("X-Content-Bytes-Limit", strconv.FormatInt(requested, 10))
	w.WriteHeader(http.StatusOK)

	buf := make([]byte, 32*1024)
	for i := range buf {
		buf[i] = byte(i)
	}

	var sent int64
	flusher, _ := w.(http.Flusher)
	for sent < requested {
		if time.Now().After(deadline) {
			break
		}
		chunk := int64(len(buf))
		if requested-sent < chunk {
			chunk = requested - sent
		}
		if err := s.limiter.AddDownload(claims.JTI, time.Unix(claims.EXP, 0), chunk, maxBytes); err != nil {
			break
		}
		n, err := w.Write(buf[:chunk])
		sent += int64(n)
		if err != nil {
			return
		}
		if flusher != nil {
			flusher.Flush()
		}
	}
}

func (s *Server) handleUpload(w http.ResponseWriter, r *http.Request) {
	claims, ok := s.authorize(w, r, token.ScopeUp)
	if !ok {
		return
	}
	now := s.now()
	if err := s.limiter.BeginTransfer(claims.JTI, time.Unix(claims.EXP, 0), now); err != nil {
		writeError(w, http.StatusTooManyRequests, "concurrency_limited", "Un transfert est déjà en cours pour cette session, ou le serveur est saturé.")
		return
	}
	defer s.limiter.EndTransfer(claims.JTI)

	maxBytes := min64(claims.MUB, s.cfg.UploadMaxBytes)
	maxDuration := time.Duration(minInt(claims.MDS, s.cfg.TransferMaxSeconds)) * time.Second
	started := time.Now()

	limited := http.MaxBytesReader(w, r.Body, maxBytes+1)
	defer limited.Close()

	var received int64
	buf := make([]byte, 32*1024)
	for {
		if time.Since(started) > maxDuration {
			writeError(w, http.StatusRequestTimeout, "duration_limited", "La durée maximale d'envoi est dépassée.")
			return
		}
		n, err := limited.Read(buf)
		if n > 0 {
			received += int64(n)
			if received > maxBytes {
				writeError(w, http.StatusRequestEntityTooLarge, "volume_limited", "Le volume d'envoi autorisé pour cette session est dépassé.")
				return
			}
			if addErr := s.limiter.AddUpload(claims.JTI, time.Unix(claims.EXP, 0), int64(n), maxBytes); addErr != nil {
				writeError(w, http.StatusRequestEntityTooLarge, "volume_limited", "Le volume d'envoi autorisé pour cette session est atteint.")
				return
			}
		}
		if errors.Is(err, io.EOF) {
			break
		}
		if err != nil {
			var maxErr *http.MaxBytesError
			if errors.As(err, &maxErr) {
				writeError(w, http.StatusRequestEntityTooLarge, "volume_limited", "Le volume d'envoi autorisé pour cette session est dépassé.")
				return
			}
			writeError(w, http.StatusBadRequest, "validation_failed", "Le flux d'envoi est illisible.")
			return
		}
	}

	elapsed := time.Since(started)
	writeJSON(w, http.StatusOK, map[string]any{
		"session_id":                claims.SID,
		"bytes_received":            received,
		"duration_ms":               elapsed.Milliseconds(),
		"protocol":                  "http-tcp",
		"server_unix_ms":            s.now().UnixMilli(),
		"measurement_server_status": s.explicitStatus(),
	})
}

func (s *Server) explicitStatus() string {
	return "ok"
}

func (s *Server) authorize(w http.ResponseWriter, r *http.Request, scope string) (token.Claims, bool) {
	raw := bearer(r)
	if raw == "" {
		writeError(w, http.StatusUnauthorized, "unauthenticated", "Jeton de mesure requis.")
		return token.Claims{}, false
	}
	claims, err := token.Parse(s.cfg.TokenSecret, raw, s.now())
	if err != nil {
		code := "measurement_token_invalid"
		message := "Jeton de mesure invalide."
		status := http.StatusUnauthorized
		if errors.Is(err, token.ErrExpired) {
			code = "measurement_session_expired"
			message = "Jeton de mesure expiré."
		}
		writeError(w, status, code, message)
		return token.Claims{}, false
	}
	if !claims.HasScope(scope) {
		writeError(w, http.StatusForbidden, "forbidden", "Ce jeton n'autorise pas cette opération.")
		return token.Claims{}, false
	}
	if !s.limiter.AllowRequest(clientIP(r), claims.JTI, s.now()) {
		writeError(w, http.StatusTooManyRequests, "rate_limited", "Trop de requêtes. Réessayez plus tard.")
		return token.Claims{}, false
	}
	return claims, true
}

func bearer(r *http.Request) string {
	header := r.Header.Get("Authorization")
	if strings.HasPrefix(strings.ToLower(header), "bearer ") {
		return strings.TrimSpace(header[7:])
	}
	return ""
}

func clientIP(r *http.Request) string {
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return r.RemoteAddr
	}
	return host
}

func writeJSON(w http.ResponseWriter, status int, payload any) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	if err := json.NewEncoder(w).Encode(payload); err != nil {
		log.Printf("encode json: %v", err)
	}
}

func writeError(w http.ResponseWriter, status int, code, message string) {
	writeJSON(w, status, map[string]any{
		"error": map[string]any{
			"code":    code,
			"message": message,
		},
	})
}

func min64(a, b int64) int64 {
	if a <= 0 {
		return b
	}
	if b <= 0 || a < b {
		return a
	}
	return b
}

func minInt(a, b int) int {
	if a <= 0 {
		return b
	}
	if b <= 0 || a < b {
		return a
	}
	return b
}
