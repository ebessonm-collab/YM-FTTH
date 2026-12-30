# Scripts

## Rôle

Scripts d'aide au développement local, en PowerShell pour Windows et en bash pour les autres environnements.

## Phase 1

| Script | Rôle |
| --- | --- |
| `check-prerequisites.ps1` / `.sh` | Vérifie PHP, Composer, Node, Flutter, Docker |
| `start-infra.ps1` / `.sh` | Démarre PostgreSQL + PostGIS |
| `setup-local.ps1` / `.sh` | Prépare base, Laravel, dashboard et Flutter |
| `start-backend.ps1` / `.sh` | Lance l'API sur le port 8000 |
| `start-dashboard.ps1` / `.sh` | Lance le dashboard sur le port 5173 |
| `start-measurement.ps1` / `.sh` | Construit et démarre le serveur Go sur le port 8085 |
| `stop-measurement.ps1` / `.sh` | Arrête le serveur de mesure |
| `e2e-measurement.sh` | Mesure locale réelle Laravel → Go → Laravel |

Sous Windows, depuis `D:\PROJETS\YM-FTTH` :

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\setup-local.ps1
powershell -ExecutionPolicy Bypass -File .\scripts\start-backend.ps1
powershell -ExecutionPolicy Bypass -File .\scripts\start-dashboard.ps1
```
