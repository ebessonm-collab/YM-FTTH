package limit

import (
	"sync"
	"time"
)

type windowCounter struct {
	count     int
	windowEnd time.Time
}

type tokenUsage struct {
	downloadBytes int64
	uploadBytes   int64
	inFlight      int
	expiresAt     time.Time
}

// Limiter applique les plafonds de fréquence, de volume et de concurrence.
type Limiter struct {
	mu                   sync.Mutex
	ipHits               map[string]*windowCounter
	tokenHits            map[string]*windowCounter
	healthHits           map[string]*windowCounter
	usage                map[string]*tokenUsage
	globalInFlight       int
	ipRatePerMinute      int
	tokenRatePerMinute   int
	healthRatePerMinute  int
	maxConcurrentGlobal  int
	maxConcurrentByToken int
}

func New(ipRate, tokenRate, healthRate, maxGlobal, maxPerToken int) *Limiter {
	return &Limiter{
		ipHits:               make(map[string]*windowCounter),
		tokenHits:            make(map[string]*windowCounter),
		healthHits:           make(map[string]*windowCounter),
		usage:                make(map[string]*tokenUsage),
		ipRatePerMinute:      max(1, ipRate),
		tokenRatePerMinute:   max(1, tokenRate),
		healthRatePerMinute:  max(1, healthRate),
		maxConcurrentGlobal:  max(1, maxGlobal),
		maxConcurrentByToken: max(1, maxPerToken),
	}
}

func (l *Limiter) AllowHealth(ip string, now time.Time) bool {
	l.mu.Lock()
	defer l.mu.Unlock()
	l.gcLocked(now)
	return l.allowLocked(l.healthHits, ip, l.healthRatePerMinute, now)
}

func (l *Limiter) AllowRequest(ip, jti string, now time.Time) bool {
	l.mu.Lock()
	defer l.mu.Unlock()
	l.gcLocked(now)
	if !l.allowLocked(l.ipHits, ip, l.ipRatePerMinute, now) {
		return false
	}
	return l.allowLocked(l.tokenHits, jti, l.tokenRatePerMinute, now)
}

func (l *Limiter) BeginTransfer(jti string, expiresAt time.Time, now time.Time) error {
	l.mu.Lock()
	defer l.mu.Unlock()
	l.gcLocked(now)
	if l.globalInFlight >= l.maxConcurrentGlobal {
		return ErrConcurrency
	}
	usage := l.usageForLocked(jti, expiresAt)
	if usage.inFlight >= l.maxConcurrentByToken {
		return ErrConcurrency
	}
	usage.inFlight++
	l.globalInFlight++
	return nil
}

func (l *Limiter) EndTransfer(jti string) {
	l.mu.Lock()
	defer l.mu.Unlock()
	usage, ok := l.usage[jti]
	if !ok {
		return
	}
	if usage.inFlight > 0 {
		usage.inFlight--
	}
	if l.globalInFlight > 0 {
		l.globalInFlight--
	}
}

func (l *Limiter) AddDownload(jti string, expiresAt time.Time, n int64, maxBytes int64) error {
	l.mu.Lock()
	defer l.mu.Unlock()
	usage := l.usageForLocked(jti, expiresAt)
	if usage.downloadBytes+n > maxBytes {
		return ErrVolume
	}
	usage.downloadBytes += n
	return nil
}

func (l *Limiter) AddUpload(jti string, expiresAt time.Time, n int64, maxBytes int64) error {
	l.mu.Lock()
	defer l.mu.Unlock()
	usage := l.usageForLocked(jti, expiresAt)
	if usage.uploadBytes+n > maxBytes {
		return ErrVolume
	}
	usage.uploadBytes += n
	return nil
}

func (l *Limiter) RemainingDownload(jti string, maxBytes int64) int64 {
	l.mu.Lock()
	defer l.mu.Unlock()
	usage, ok := l.usage[jti]
	if !ok {
		return maxBytes
	}
	left := maxBytes - usage.downloadBytes
	if left < 0 {
		return 0
	}
	return left
}

func (l *Limiter) usageForLocked(jti string, expiresAt time.Time) *tokenUsage {
	usage, ok := l.usage[jti]
	if !ok {
		usage = &tokenUsage{expiresAt: expiresAt}
		l.usage[jti] = usage
	}
	return usage
}

func (l *Limiter) allowLocked(store map[string]*windowCounter, key string, limit int, now time.Time) bool {
	counter, ok := store[key]
	if !ok || now.After(counter.windowEnd) {
		store[key] = &windowCounter{count: 1, windowEnd: now.Add(time.Minute)}
		return true
	}
	if counter.count >= limit {
		return false
	}
	counter.count++
	return true
}

func (l *Limiter) gcLocked(now time.Time) {
	for key, usage := range l.usage {
		if usage.inFlight == 0 && now.After(usage.expiresAt.Add(time.Minute)) {
			delete(l.usage, key)
		}
	}
}

var (
	ErrConcurrency = errString("concurrency_limited")
	ErrVolume      = errString("volume_limited")
)

type errString string

func (e errString) Error() string { return string(e) }
