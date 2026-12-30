# Mobile — Application Flutter

## Rôle

Application abonné : authentification, tableau de bord, lancement des tests, collecte des informations autorisées, diagnostics, historique, signalements et notifications.

Un résultat mesuré depuis le téléphone n'est pas une mesure officielle de Moov.

## État

Phase 1 : projet Flutter, cible Android d'abord. L'écran de socle appelle `GET /api/v1/health`.

URL par défaut sur émulateur Android : `http://10.0.2.2:8000/api/v1`.

## Lancement local

```powershell
cd D:\PROJETS\YM-FTTH\mobile
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

Sur téléphone physique, remplacer `10.0.2.2` par l'adresse IP locale du PC Windows.

Vérifications :

```powershell
flutter analyze
flutter test
```
