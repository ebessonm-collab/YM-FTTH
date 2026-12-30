# Mobile — Application Flutter

## Rôle

Application abonné : authentification, tableau de bord, lancement des tests, collecte des informations autorisées, diagnostics, historique, signalements et notifications.

Un résultat mesuré depuis le téléphone n'est pas une mesure officielle de Moov.

## État

Phase 5 : connexion Bearer Sanctum, test réel, diagnostic, création et suivi des signalements, feedback, notifications in-app. La perte de paquets reste « non disponible ». Le téléversement de pièces jointes n'est pas disponible sur mobile ; le sélecteur de fichiers est différé à la Phase 8.

URL par défaut sur émulateur Android : `http://10.0.2.2:8000/api/v1` et `http://10.0.2.2:8085`.

## Lancement local

```powershell
cd D:\PROJETS\YM-FTTH\mobile
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1 --dart-define=MEASUREMENT_BASE_URL=http://10.0.2.2:8085
```

Sur téléphone physique, remplacer `10.0.2.2` par l'adresse IP locale du PC Windows.

Vérifications :

```powershell
flutter analyze
flutter test
```
