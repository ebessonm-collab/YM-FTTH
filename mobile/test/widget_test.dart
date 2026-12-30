import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:moov_connect_ai/auth_api.dart';
import 'package:moov_connect_ai/health_api.dart';
import 'package:moov_connect_ai/main.dart';
import 'package:moov_connect_ai/measurement_api.dart';
import 'package:moov_connect_ai/token_store.dart';

void main() {
  testWidgets(
    'affiche la connexion puis le socle après authentification simulée',
    (tester) async {
      final store = MemoryTokenStore();
      final client = MockClient((request) async {
        if (request.url.path.endsWith('/auth/me')) {
          final auth = request.headers['Authorization'];
          if (auth == 'Bearer test-token') {
            return http.Response(
              _meJson,
              200,
              headers: {'content-type': 'application/json'},
            );
          }
          return http.Response(
            '{"error":{"code":"unauthenticated","message":"Authentification requise."}}',
            401,
            headers: {'content-type': 'application/json'},
          );
        }

        if (request.url.path.endsWith('/auth/login')) {
          expect(request.body, contains('"client":"mobile"'));
          return http.Response(
            _loginJson,
            200,
            headers: {'content-type': 'application/json'},
          );
        }

        if (request.url.path.endsWith('/health')) {
          return http.Response(
            _healthJson,
            200,
            headers: {'content-type': 'application/json'},
          );
        }

        if (request.method == 'GET' && request.url.path.endsWith('/tests')) {
          return http.Response(
            '{"data":[],"meta":{"request_id":"x","demo_mode":true,"page":1,"per_page":20,"total":0}}',
            200,
            headers: {'content-type': 'application/json'},
          );
        }

        if (request.url.path.endsWith('/auth/logout')) {
          return http.Response(
            '{"data":{"logged_out":true},"meta":{"request_id":"x","demo_mode":true}}',
            200,
            headers: {'content-type': 'application/json'},
          );
        }

        return http.Response(
          '{"error":{"code":"not_found","message":"introuvable"}}',
          404,
        );
      });

      await tester.pumpWidget(
        MoovConnectApp(
          healthApi: HealthApi(
            client: client,
            baseUrl: 'http://10.0.2.2:8000/api/v1',
          ),
          authApi: AuthApi(
            client: client,
            baseUrl: 'http://10.0.2.2:8000/api/v1',
            tokenStore: store,
          ),
          measurementApi: MeasurementApi(
            client: client,
            apiBaseUrl: 'http://10.0.2.2:8000/api/v1',
            measurementBaseUrl: 'http://10.0.2.2:8085',
            tokenStore: store,
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Moov Connect AI — connexion'), findsOneWidget);
      expect(
        find.textContaining('Données de démonstration / simulation'),
        findsOneWidget,
      );

      await tester.enterText(
        find.byType(TextField).at(1),
        'DemoLocalOnly-2026!',
      );
      await tester.tap(find.text('Se connecter'));
      await tester.pumpAndSettle();

      expect(find.textContaining('Connecté : Abonné Démo'), findsOneWidget);
      expect(find.textContaining('moov-connect-ai-api'), findsNothing);
      expect(find.textContaining('API : ok'), findsOneWidget);
      expect(find.text('Lancer un test réel'), findsOneWidget);
      expect(find.textContaining('non disponible'), findsNothing);
      expect(await store.read(), 'test-token');
    },
  );

  test('le client d’authentification refuse une réponse sans jeton', () async {
    final client = MockClient((request) async {
      return http.Response(
        '{"data":{"auth_mode":"cookie","user":{"id":1,"name":"X","email":"x@example.test","account_kind":"standard","roles":["subscriber"],"email_verified":true,"is_simulated":false}},"meta":{"request_id":"x","demo_mode":true}}',
        200,
        headers: {'content-type': 'application/json'},
      );
    });

    final api = AuthApi(
      client: client,
      baseUrl: 'http://10.0.2.2:8000/api/v1',
      tokenStore: MemoryTokenStore(),
    );

    expect(
      () => api.login(email: 'x@example.test', password: 'secret-secret'),
      throwsException,
    );
  });

  test('l’historique n’invente pas une perte de paquets', () async {
    final store = MemoryTokenStore();
    await store.write('test-token');
    final client = MockClient((request) async {
      return http.Response(
        '''
{
  "data": [
    {
      "id": "3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210",
      "status": "completed",
      "created_at": "2026-12-30T15:00:00Z",
      "is_simulated": false,
      "server": {"name": "Serveur de mesure prototype local", "base_url": "http://10.0.2.2:8085"},
      "measurement": {
        "download_mbps": 11.2,
        "upload_mbps": 3.4,
        "rtt_ms": 12.0,
        "jitter_ms": 1.5,
        "jitter_available": true,
        "packet_loss_pct": null,
        "packet_loss_available": false,
        "packet_loss_label": "non disponible"
      }
    }
  ],
  "meta": {"request_id": "x", "demo_mode": true, "page": 1, "per_page": 20, "total": 1}
}
''',
        200,
        headers: {'content-type': 'application/json'},
      );
    });

    final api = MeasurementApi(
      client: client,
      apiBaseUrl: 'http://10.0.2.2:8000/api/v1',
      tokenStore: store,
    );
    final history = await api.history();
    expect(history, hasLength(1));
    expect(history.first.packetLossAvailable, isFalse);
    expect(history.first.packetLossLabel, 'non disponible');
    expect(history.first.isSimulated, isFalse);
  });
}

const _loginJson = '''
{
  "data": {
    "auth_mode": "token",
    "token": "test-token",
    "token_type": "Bearer",
    "user": {
      "id": 1,
      "name": "Abonné Démo",
      "email": "abonne.demo@example.test",
      "account_kind": "demo",
      "roles": ["subscriber"],
      "email_verified": true,
      "is_simulated": true
    }
  },
  "meta": {"request_id": "mobile-login", "demo_mode": true}
}
''';

const _meJson = '''
{
  "data": {
    "id": 1,
    "name": "Abonné Démo",
    "email": "abonne.demo@example.test",
    "account_kind": "demo",
    "roles": ["subscriber"],
    "email_verified": true,
    "is_simulated": true
  },
  "meta": {"request_id": "mobile-me", "demo_mode": true}
}
''';

const _healthJson = '''
{
  "data": {
    "status": "ok",
    "service": "moov-connect-ai-api",
    "version": "0.2.0",
    "database": "ok",
    "postgis": "ok"
  },
  "meta": {
    "request_id": "mobile-test-id",
    "demo_mode": true
  }
}
''';
