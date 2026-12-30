package limit

import (
	"testing"
	"time"
)

func TestRateLimitByIP(t *testing.T) {
	limiter := New(2, 100, 10, 4, 1)
	now := time.Unix(1_800_000_000, 0)
	if !limiter.AllowRequest("1.1.1.1", "jti-a", now) {
		t.Fatal("première requête refusée")
	}
	if !limiter.AllowRequest("1.1.1.1", "jti-b", now) {
		t.Fatal("deuxième requête refusée")
	}
	if limiter.AllowRequest("1.1.1.1", "jti-c", now) {
		t.Fatal("la limite IP aurait dû bloquer")
	}
}

func TestVolumeLimit(t *testing.T) {
	limiter := New(100, 100, 10, 4, 1)
	exp := time.Now().Add(time.Minute)
	if err := limiter.AddDownload("jti", exp, 800, 1000); err != nil {
		t.Fatal(err)
	}
	if err := limiter.AddDownload("jti", exp, 300, 1000); err != ErrVolume {
		t.Fatalf("attendu ErrVolume, obtenu %v", err)
	}
}

func TestConcurrencyLimit(t *testing.T) {
	limiter := New(100, 100, 10, 2, 1)
	now := time.Now()
	exp := now.Add(time.Minute)
	if err := limiter.BeginTransfer("jti-1", exp, now); err != nil {
		t.Fatal(err)
	}
	if err := limiter.BeginTransfer("jti-1", exp, now); err != ErrConcurrency {
		t.Fatalf("attendu concurrence par jeton, obtenu %v", err)
	}
	if err := limiter.BeginTransfer("jti-2", exp, now); err != nil {
		t.Fatal(err)
	}
	if err := limiter.BeginTransfer("jti-3", exp, now); err != ErrConcurrency {
		t.Fatalf("attendu concurrence globale, obtenu %v", err)
	}
	limiter.EndTransfer("jti-1")
	if err := limiter.BeginTransfer("jti-3", exp, now); err != nil {
		t.Fatal(err)
	}
}
