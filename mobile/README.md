# Mobile — Application Flutter

## Rôle

Application abonné : authentification, tableau de bord, lancement des tests, collecte des informations autorisées, diagnostics, historique, signalements et notifications.

Un résultat mesuré depuis le téléphone n'est pas une mesure officielle de Moov.

## État

Préparation Phase 4 : connexion par jeton Bearer Sanctum, test réel vers le serveur Go, historique, collecte Wi-Fi facultative (RSSI, liaison, fréquence/bande, état). SSID et BSSID non collectés. La perte de paquets reste « non disponible ».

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
