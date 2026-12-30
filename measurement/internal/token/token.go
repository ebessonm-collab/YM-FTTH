package token

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"strings"
	"time"
)

const (
	Prefix    = "mct1"
	Version   = 1
	ScopePing = "ping"
	ScopeDown = "download"
	ScopeUp   = "upload"
	ScopeCfg  = "config"
	clockSkew = 30 * time.Second
)

var (
	ErrMalformed = errors.New("jeton mal formé")
	ErrSignature = errors.New("signature de jeton invalide")
	ErrExpired   = errors.New("jeton expiré")
	ErrNotYet    = errors.New("jeton pas encore valide")
	ErrScope     = errors.New("périmètre de jeton insuffisant")
	ErrVersion   = errors.New("version de jeton inconnue")
	ErrSecret    = errors.New("secret de jeton absent")
)

// Claims décrit le jeton temporaire signé émis par Laravel.
type Claims struct {
	V   int      `json:"v"`
	SID string   `json:"sid"`
	UID int64    `json:"uid"`
	SRV string   `json:"srv"`
	SCP []string `json:"scp"`
	IAT int64    `json:"iat"`
	EXP int64    `json:"exp"`
	JTI string   `json:"jti"`
	MDB int64    `json:"mdb"`
	MUB int64    `json:"mub"`
	MDS int      `json:"mds"`
}

func (c Claims) HasScope(scope string) bool {
	for _, item := range c.SCP {
		if item == scope {
			return true
		}
	}
	return false
}

func (c Claims) Expired(now time.Time) bool {
	return now.After(time.Unix(c.EXP, 0).Add(clockSkew))
}

// Sign construit un jeton mct1.<payload>.<signature>.
func Sign(secret string, claims Claims) (string, error) {
	if strings.TrimSpace(secret) == "" {
		return "", ErrSecret
	}
	if claims.V == 0 {
		claims.V = Version
	}
	payload, err := json.Marshal(claims)
	if err != nil {
		return "", err
	}
	payloadB64 := base64.RawURLEncoding.EncodeToString(payload)
	signingInput := Prefix + "." + payloadB64
	mac := hmac.New(sha256.New, []byte(secret))
	_, _ = mac.Write([]byte(signingInput))
	sig := base64.RawURLEncoding.EncodeToString(mac.Sum(nil))
	return signingInput + "." + sig, nil
}

// Parse vérifie le format, la signature HMAC-SHA256, la version et l'expiration.
func Parse(secret, raw string, now time.Time) (Claims, error) {
	var claims Claims
	if strings.TrimSpace(secret) == "" {
		return claims, ErrSecret
	}
	parts := strings.Split(raw, ".")
	if len(parts) != 3 || parts[0] != Prefix || parts[1] == "" || parts[2] == "" {
		return claims, ErrMalformed
	}
	signingInput := parts[0] + "." + parts[1]
	mac := hmac.New(sha256.New, []byte(secret))
	_, _ = mac.Write([]byte(signingInput))
	expected := mac.Sum(nil)
	given, err := base64.RawURLEncoding.DecodeString(parts[2])
	if err != nil {
		return claims, ErrMalformed
	}
	if !hmac.Equal(expected, given) {
		return claims, ErrSignature
	}
	payload, err := base64.RawURLEncoding.DecodeString(parts[1])
	if err != nil {
		return claims, ErrMalformed
	}
	if err := json.Unmarshal(payload, &claims); err != nil {
		return claims, ErrMalformed
	}
	if claims.V != Version {
		return claims, ErrVersion
	}
	if claims.SID == "" || claims.JTI == "" || claims.SRV == "" {
		return claims, ErrMalformed
	}
	if claims.IAT > 0 && now.Add(clockSkew).Before(time.Unix(claims.IAT, 0)) {
		return claims, ErrNotYet
	}
	if claims.EXP <= 0 || claims.Expired(now) {
		return claims, ErrExpired
	}
	return claims, nil
}

func Hash(raw string) string {
	sum := sha256.Sum256([]byte(raw))
	return fmt.Sprintf("%x", sum)
}
