package token

import (
	"testing"
	"time"
)

func sampleClaims(now time.Time) Claims {
	return Claims{
		V:   Version,
		SID: "3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210",
		UID: 1,
		SRV: "b2e0c1a4-1111-4222-8333-444455556666",
		SCP: []string{ScopeCfg, ScopePing, ScopeDown, ScopeUp},
		IAT: now.Unix(),
		EXP: now.Add(15 * time.Minute).Unix(),
		JTI: "aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee",
		MDB: 1024,
		MUB: 1024,
		MDS: 20,
	}
}

func TestSignAndParseRoundTrip(t *testing.T) {
	now := time.Unix(1_800_000_000, 0)
	raw, err := Sign("secret-local-test", sampleClaims(now))
	if err != nil {
		t.Fatal(err)
	}
	claims, err := Parse("secret-local-test", raw, now)
	if err != nil {
		t.Fatal(err)
	}
	if claims.SID != sampleClaims(now).SID {
		t.Fatalf("sid inattendu: %s", claims.SID)
	}
	if !claims.HasScope(ScopeDown) {
		t.Fatal("scope download manquant")
	}
}

func TestParseRejectsInvalidSignature(t *testing.T) {
	now := time.Unix(1_800_000_000, 0)
	raw, err := Sign("secret-local-test", sampleClaims(now))
	if err != nil {
		t.Fatal(err)
	}
	if _, err := Parse("autre-secret", raw, now); err != ErrSignature {
		t.Fatalf("attendu ErrSignature, obtenu %v", err)
	}
}

func TestParseRejectsExpiredToken(t *testing.T) {
	now := time.Unix(1_800_000_000, 0)
	claims := sampleClaims(now)
	claims.EXP = now.Add(-2 * time.Minute).Unix()
	raw, err := Sign("secret-local-test", claims)
	if err != nil {
		t.Fatal(err)
	}
	if _, err := Parse("secret-local-test", raw, now); err != ErrExpired {
		t.Fatalf("attendu ErrExpired, obtenu %v", err)
	}
}

func TestParseRejectsMalformedToken(t *testing.T) {
	now := time.Unix(1_800_000_000, 0)
	if _, err := Parse("secret-local-test", "pas-un-jeton", now); err != ErrMalformed {
		t.Fatalf("attendu ErrMalformed, obtenu %v", err)
	}
}

func TestHashIsStable(t *testing.T) {
	if Hash("abc") != Hash("abc") {
		t.Fatal("hash instable")
	}
	if Hash("abc") == Hash("abd") {
		t.Fatal("hash collision")
	}
}
