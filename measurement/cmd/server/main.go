package main

import (
	"log"
	"net/http"

	"moov-connect/measurement/internal/config"
	"moov-connect/measurement/internal/httpserver"
)

func main() {
	cfg := config.Load()
	if cfg.TokenSecret == "" {
		log.Fatal("MEASUREMENT_TOKEN_SECRET est obligatoire. Ne pas démarrer sans secret partagé avec Laravel.")
	}

	server := httpserver.New(cfg)
	httpServer := &http.Server{
		Addr:         cfg.Addr(),
		Handler:      server.Handler(),
		ReadTimeout:  cfg.ReadTimeout,
		WriteTimeout: cfg.WriteTimeout,
	}

	log.Printf("serveur de mesure Moov Connect AI écoute sur %s (protocole HTTP/TCP, sans accès PostgreSQL)", cfg.Addr())
	if err := httpServer.ListenAndServe(); err != nil && err != http.ErrServerClosed {
		log.Fatal(err)
	}
}
