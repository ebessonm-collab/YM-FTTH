package config

import (
	"os"
	"strconv"
	"strings"
	"time"
)

type Config struct {
	Env                    string
	Host                   string
	Port                   string
	TokenSecret            string
	Version                string
	DemoMode               bool
	HealthRatePerMinute    int
	TokenRatePerMinute     int
	IPRatePerMinute        int
	MaxConcurrentGlobal    int
	MaxConcurrentPerToken  int
	DownloadMaxBytes       int64
	UploadMaxBytes         int64
	TransferMaxSeconds     int
	PingSamplesRecommended int
	ReadTimeout            time.Duration
	WriteTimeout           time.Duration
}

func Load() Config {
	return Config{
		Env:                    env("APP_ENV", "local"),
		Host:                   env("MEASUREMENT_HOST", "0.0.0.0"),
		Port:                   env("MEASUREMENT_PORT", "8085"),
		TokenSecret:            env("MEASUREMENT_TOKEN_SECRET", ""),
		Version:                env("MEASUREMENT_VERSION", "0.3.0"),
		DemoMode:               envBool("DEMO_MODE", true),
		HealthRatePerMinute:    envInt("MEASUREMENT_HEALTH_RATE_PER_MINUTE", 60),
		TokenRatePerMinute:     envInt("MEASUREMENT_TOKEN_RATE_PER_MINUTE", 120),
		IPRatePerMinute:        envInt("MEASUREMENT_IP_RATE_PER_MINUTE", 180),
		MaxConcurrentGlobal:    envInt("MEASUREMENT_MAX_CONCURRENT", 8),
		MaxConcurrentPerToken:  envInt("MEASUREMENT_MAX_CONCURRENT_PER_TOKEN", 1),
		DownloadMaxBytes:       envInt64("MEASUREMENT_DOWNLOAD_MAX_BYTES", 25*1024*1024),
		UploadMaxBytes:         envInt64("MEASUREMENT_UPLOAD_MAX_BYTES", 10*1024*1024),
		TransferMaxSeconds:     envInt("MEASUREMENT_TRANSFER_MAX_SECONDS", 20),
		PingSamplesRecommended: envInt("MEASUREMENT_PING_SAMPLES", 10),
		ReadTimeout:            30 * time.Second,
		WriteTimeout:           30 * time.Second,
	}
}

func (c Config) Addr() string {
	return c.Host + ":" + c.Port
}

func env(key, fallback string) string {
	value := strings.TrimSpace(os.Getenv(key))
	if value == "" {
		return fallback
	}
	return value
}

func envInt(key string, fallback int) int {
	value := strings.TrimSpace(os.Getenv(key))
	if value == "" {
		return fallback
	}
	parsed, err := strconv.Atoi(value)
	if err != nil {
		return fallback
	}
	return parsed
}

func envInt64(key string, fallback int64) int64 {
	value := strings.TrimSpace(os.Getenv(key))
	if value == "" {
		return fallback
	}
	parsed, err := strconv.ParseInt(value, 10, 64)
	if err != nil {
		return fallback
	}
	return parsed
}

func envBool(key string, fallback bool) bool {
	value := strings.TrimSpace(strings.ToLower(os.Getenv(key)))
	if value == "" {
		return fallback
	}
	return value == "1" || value == "true" || value == "yes"
}
