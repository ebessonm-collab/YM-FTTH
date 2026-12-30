package httpserver

import (
	"bytes"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"

	"moov-connect/measurement/internal/config"
	"moov-connect/measurement/internal/token"
)

func testConfig() config.Config {
	return config.Config{
		TokenSecret:            "secret-local-test",
		Version:                "0.3.1",
		DemoMode:               true,
		HealthRatePerMinute:    60,
		TokenRatePerMinute:     120,
		IPRatePerMinute:        180,
		MaxConcurrentGlobal:    8,
		MaxConcurrentPerToken:  1,
		DownloadMaxBytes:       64 * 1024,
		UploadMaxBytes:         32 * 1024,
		TransferMaxSeconds:     20,
		PingSamplesRecommended: 10,
	}
}

func issueToken(t *testing.T, cfg config.Config, mutate func(*token.Claims)) string {
	t.Helper()
	now := time.Now()
	claims := token.Claims{
		V:   token.Version,
		SID: "3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210",
		UID: 1,
		SRV: "b2e0c1a4-1111-4222-8333-444455556666",
		SCP: []string{token.ScopeCfg, token.ScopePing, token.ScopeDown, token.ScopeUp},
		IAT: now.Unix(),
		EXP: now.Add(15 * time.Minute).Unix(),
		JTI: "aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee",
		MDB: cfg.DownloadMaxBytes,
		MUB: cfg.UploadMaxBytes,
		MDS: cfg.TransferMaxSeconds,
	}
	if mutate != nil {
		mutate(&claims)
	}
	raw, err := token.Sign(cfg.TokenSecret, claims)
	if err != nil {
		t.Fatal(err)
	}
	return raw
}

func TestHealthIsPublic(t *testing.T) {
	srv := New(testConfig())
	req := httptest.NewRequest(http.MethodGet, "/health", nil)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("status %d", rec.Code)
	}
	var payload map[string]any
	if err := json.Unmarshal(rec.Body.Bytes(), &payload); err != nil {
		t.Fatal(err)
	}
	if payload["status"] != "ok" {
		t.Fatalf("payload %#v", payload)
	}
	if payload["measurement_server_status"] != "ok" {
		t.Fatalf("missing explicit measurement_server_status: %#v", payload)
	}
}

func TestProtectedRoutesRejectMissingToken(t *testing.T) {
	srv := New(testConfig())
	for _, path := range []string{"/config", "/ping", "/download"} {
		req := httptest.NewRequest(http.MethodGet, path, nil)
		rec := httptest.NewRecorder()
		srv.Handler().ServeHTTP(rec, req)
		if rec.Code != http.StatusUnauthorized {
			t.Fatalf("%s status %d", path, rec.Code)
		}
	}
}

func TestInvalidAndExpiredTokensAreRejected(t *testing.T) {
	cfg := testConfig()
	srv := New(cfg)

	req := httptest.NewRequest(http.MethodGet, "/ping", nil)
	req.Header.Set("Authorization", "Bearer jeton-invalide")
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusUnauthorized {
		t.Fatalf("jeton invalide: %d", rec.Code)
	}

	expired := issueToken(t, cfg, func(c *token.Claims) {
		c.EXP = time.Now().Add(-2 * time.Minute).Unix()
		c.IAT = time.Now().Add(-20 * time.Minute).Unix()
	})
	req = httptest.NewRequest(http.MethodGet, "/ping", nil)
	req.Header.Set("Authorization", "Bearer "+expired)
	rec = httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusUnauthorized {
		t.Fatalf("jeton expiré: %d", rec.Code)
	}
	if !bytes.Contains(rec.Body.Bytes(), []byte("measurement_session_expired")) {
		t.Fatalf("corps: %s", rec.Body.String())
	}
}

func TestDownloadAndUploadTransfers(t *testing.T) {
	cfg := testConfig()
	srv := New(cfg)
	raw := issueToken(t, cfg, nil)

	req := httptest.NewRequest(http.MethodGet, "/download?bytes=4096", nil)
	req.Header.Set("Authorization", "Bearer "+raw)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("download status %d body %s", rec.Code, rec.Body.String())
	}
	if rec.Body.Len() != 4096 {
		t.Fatalf("download bytes %d", rec.Body.Len())
	}
	if rec.Header().Get("X-Measurement-Server-Status") != "ok" {
		t.Fatalf("download missing explicit server status")
	}

	body := bytes.Repeat([]byte("a"), 2048)
	req = httptest.NewRequest(http.MethodPost, "/upload", bytes.NewReader(body))
	req.Header.Set("Authorization", "Bearer "+raw)
	rec = httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("upload status %d body %s", rec.Code, rec.Body.String())
	}
	var payload map[string]any
	if err := json.Unmarshal(rec.Body.Bytes(), &payload); err != nil {
		t.Fatal(err)
	}
	if int(payload["bytes_received"].(float64)) != 2048 {
		t.Fatalf("upload payload %#v", payload)
	}
	if payload["measurement_server_status"] != "ok" {
		t.Fatalf("upload missing explicit server status: %#v", payload)
	}
}

func TestConfigAndPingExposeExplicitServerStatus(t *testing.T) {
	cfg := testConfig()
	srv := New(cfg)
	raw := issueToken(t, cfg, nil)

	for _, path := range []string{"/config", "/ping"} {
		req := httptest.NewRequest(http.MethodGet, path, nil)
		req.Header.Set("Authorization", "Bearer "+raw)
		rec := httptest.NewRecorder()
		srv.Handler().ServeHTTP(rec, req)
		if rec.Code != http.StatusOK {
			t.Fatalf("%s status %d", path, rec.Code)
		}
		var payload map[string]any
		if err := json.Unmarshal(rec.Body.Bytes(), &payload); err != nil {
			t.Fatal(err)
		}
		if payload["measurement_server_status"] != "ok" {
			t.Fatalf("%s missing explicit server status: %#v", path, payload)
		}
	}
}

func TestUploadVolumeLimit(t *testing.T) {
	cfg := testConfig()
	cfg.UploadMaxBytes = 1024
	srv := New(cfg)
	raw := issueToken(t, cfg, func(c *token.Claims) { c.MUB = 1024 })

	body := bytes.Repeat([]byte("b"), 2048)
	req := httptest.NewRequest(http.MethodPost, "/upload", bytes.NewReader(body))
	req.Header.Set("Authorization", "Bearer "+raw)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusRequestEntityTooLarge {
		t.Fatalf("status %d body %s", rec.Code, rec.Body.String())
	}
}

func TestDownloadVolumeLimitAcrossCalls(t *testing.T) {
	cfg := testConfig()
	cfg.DownloadMaxBytes = 3000
	srv := New(cfg)
	raw := issueToken(t, cfg, func(c *token.Claims) { c.MDB = 3000 })

	req := httptest.NewRequest(http.MethodGet, "/download?bytes=3000", nil)
	req.Header.Set("Authorization", "Bearer "+raw)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusOK || rec.Body.Len() != 3000 {
		t.Fatalf("premier download %d %d", rec.Code, rec.Body.Len())
	}

	req = httptest.NewRequest(http.MethodGet, "/download?bytes=100", nil)
	req.Header.Set("Authorization", "Bearer "+raw)
	rec = httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusRequestEntityTooLarge {
		t.Fatalf("second download status %d", rec.Code)
	}
}

func TestConcurrencyLimitOnUpload(t *testing.T) {
	cfg := testConfig()
	srv := New(cfg)
	raw := issueToken(t, cfg, nil)

	pr, pw := io.Pipe()
	started := make(chan struct{})
	done := make(chan int)

	go func() {
		req := httptest.NewRequest(http.MethodPost, "/upload", pr)
		req.Header.Set("Authorization", "Bearer "+raw)
		rec := httptest.NewRecorder()
		close(started)
		srv.Handler().ServeHTTP(rec, req)
		done <- rec.Code
	}()

	<-started
	time.Sleep(50 * time.Millisecond)

	req := httptest.NewRequest(http.MethodPost, "/upload", bytes.NewReader([]byte("xyz")))
	req.Header.Set("Authorization", "Bearer "+raw)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusTooManyRequests {
		t.Fatalf("concurrence status %d body %s", rec.Code, rec.Body.String())
	}

	_ = pw.Close()
	select {
	case code := <-done:
		if code != http.StatusOK {
			t.Fatalf("premier upload %d", code)
		}
	case <-time.After(2 * time.Second):
		t.Fatal("premier upload bloqué")
	}
}

func TestRateLimit(t *testing.T) {
	cfg := testConfig()
	cfg.TokenRatePerMinute = 2
	cfg.IPRatePerMinute = 100
	srv := New(cfg)
	raw := issueToken(t, cfg, nil)

	for i := 0; i < 2; i++ {
		req := httptest.NewRequest(http.MethodGet, "/ping", nil)
		req.Header.Set("Authorization", "Bearer "+raw)
		rec := httptest.NewRecorder()
		srv.Handler().ServeHTTP(rec, req)
		if rec.Code != http.StatusOK {
			t.Fatalf("ping %d status %d", i, rec.Code)
		}
	}
	req := httptest.NewRequest(http.MethodGet, "/ping", nil)
	req.Header.Set("Authorization", "Bearer "+raw)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusTooManyRequests {
		t.Fatalf("rate limit status %d", rec.Code)
	}
}

func TestConfigDeclaresPacketLossUnavailable(t *testing.T) {
	cfg := testConfig()
	srv := New(cfg)
	raw := issueToken(t, cfg, nil)
	req := httptest.NewRequest(http.MethodGet, "/config", nil)
	req.Header.Set("Authorization", "Bearer "+raw)
	rec := httptest.NewRecorder()
	srv.Handler().ServeHTTP(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("status %d", rec.Code)
	}
	if !bytes.Contains(rec.Body.Bytes(), []byte(`"available":false`)) {
		t.Fatalf("config: %s", rec.Body.String())
	}
	if !bytes.Contains(rec.Body.Bytes(), []byte(`"label":"non disponible"`)) {
		t.Fatalf("packet loss label missing: %s", rec.Body.String())
	}
	if !bytes.Contains(rec.Body.Bytes(), []byte(`"http_response_time_variation"`)) {
		t.Fatalf("http response time variation missing: %s", rec.Body.String())
	}
	if bytes.Contains(rec.Body.Bytes(), []byte(`"jitter"`)) {
		t.Fatalf("legacy jitter key still present: %s", rec.Body.String())
	}
}
