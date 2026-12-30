# Serveur de mesure

## Rôle

Recevoir directement les tests de connectivité lancés depuis le téléphone : débit descendant, débit montant, latence et variation du temps de réponse HTTP.

Laravel crée la session et un jeton temporaire signé. Le téléphone parle ensuite à ce serveur Go. Les résultats retournent à l'API Laravel.

Ce serveur :
- n'accède pas à PostgreSQL ;
- ne produit pas le diagnostic ;
- ne conclut pas à une panne opérateur ;
- ne présente aucune mesure comme une observation officielle de Moov Africa.

## Technologie validée

Martial a validé Go + Docker Compose sous WSL2 Ubuntu, port de développement `8085`.

## Endpoints

| Méthode | Chemin | Auth | Rôle |
| --- | --- | --- | --- |
| GET | `/health` | Non, limité en débit | Disponibilité |
| GET | `/config` | Jeton de mesure | Limites et honnêteté du protocole |
| GET | `/ping` | Jeton de mesure | Échantillon RTT HTTP |
| GET | `/download` | Jeton de mesure | Flux descendant |
| POST | `/upload` | Jeton de mesure | Flux montant |

Le jeton se transmet uniquement dans `Authorization: Bearer <measurement_token>`.

## Jetons temporaires

Format : `mct1.<payload_base64url>.<signature_base64url>`

- signature : HMAC-SHA256 du texte `mct1.<payload>` avec `MEASUREMENT_TOKEN_SECRET` ;
- payload JSON : `v`, `sid`, `uid`, `srv`, `scp`, `iat`, `exp`, `jti`, `mdb`, `mub`, `mds` ;
- expiration : `MEASUREMENT_TOKEN_TTL_MINUTES`, 15 par défaut ;
- périmètre `scp` : `config`, `ping`, `download`, `upload` ;
- Laravel stocke seulement le SHA-256 du jeton, jamais le secret dans Git.

Le secret est partagé entre `backend/.env` et `measurement/.env`. Génération locale :

```bash
openssl rand -hex 32
```

## Variation du temps de réponse HTTP et perte de paquets

- Variation du temps de réponse HTTP : moyenne des écarts absolus entre temps de réponse HTTP successifs. Indicateur complémentaire. Ce n'est pas un jitter réseau au sens strict.
- Perte de paquets : **non disponible**. HTTP/TCP retransmet les segments perdus. Le serveur et l'API renvoient `packet_loss_available=false` et le libellé `non disponible`. Aucune déduction n'est faite depuis HTTP/TCP.

## Limites

Configurables par variables d'environnement : durée d'un transfert, volume descendant et montant, concurrence globale et par jeton, fréquence par IP et par jeton.

## Docker Compose sous WSL2 Ubuntu

Depuis le clone Windows, ouvrir Ubuntu WSL2 :

```bash
cd /mnt/d/PROJETS/YM-FTTH/measurement
cp .env.example .env
# Éditer .env : MEASUREMENT_TOKEN_SECRET identique à backend/.env
docker compose up -d --build
docker compose ps
docker compose logs -f
docker compose down
```

Port publié : `8085`. Le conteneur écoute sur `0.0.0.0`.

## Accès clients

| Client | URL de mesure |
| --- | --- |
| PC / WSL | `http://127.0.0.1:8085` |
| Émulateur Android | `http://10.0.2.2:8085` |
| Téléphone physique, même réseau local | `http://ADRESSE_IP_LOCALE_DU_PC:8085` |

`localhost` et `127.0.0.1` ne désignent pas le PC depuis l'émulateur ni depuis un téléphone.

Sous Windows, autoriser le port 8085 dans le pare-feu si un téléphone doit joindre le serveur. Docker Desktop doit publier le port vers l'hôte.

## Tests

```bash
cd measurement
go test ./...
```
