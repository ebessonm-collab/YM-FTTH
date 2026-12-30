import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:moov_connect_ai/auth_api.dart';
import 'package:moov_connect_ai/health_api.dart';
import 'package:moov_connect_ai/main.dart';

import 'dart:convert';

import 'package:moov_connect_ai/diagnosis_result_card.dart';
import 'package:moov_connect_ai/reports_panel.dart';
import 'package:moov_connect_ai/measurement_api.dart';
import 'package:moov_connect_ai/reports_api.dart';
import 'package:moov_connect_ai/token_store.dart';
import 'package:moov_connect_ai/wifi_info.dart';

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

        if (request.method == 'GET' &&
            (request.url.path.endsWith('/reports') ||
                request.url.path.endsWith('/notifications'))) {
          return http.Response(
            '{"data":[],"meta":{"request_id":"x","demo_mode":true}}',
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
          reportsApi: ReportsApi(
            client: client,
            apiBaseUrl: 'http://10.0.2.2:8000/api/v1',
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
      expect(find.text('Signalements'), findsOneWidget);
      expect(
        find.textContaining('Ce n\'est pas une panne confirmee'),
        findsOneWidget,
      );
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
        "http_response_time_variation_ms": 1.5,
        "http_response_time_variation_available": true,
        "packet_loss_pct": null,
        "packet_loss_available": false,
        "packet_loss_label": "non disponible"
      },
      "wifi": {
        "available": false,
        "collection_status": "not_connected_to_wifi",
        "ssid_collected": false,
        "bssid_collected": false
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
    expect(history.first.httpResponseTimeVariationMs, 1.5);
    expect(history.first.isSimulated, isFalse);
    expect(history.first.wifiCollectionStatus, 'not_connected_to_wifi');
  });

  test('la collecte Wi-Fi n’inclut jamais le SSID ni le BSSID', () {
    final snapshot = WifiSnapshot.fromMap({
      'available': true,
      'collection_status': 'collected',
      'connection_state': 'connected',
      'connection_state_status': 'available',
      'connection_state_source': 'android_connectivity_manager',
      'rssi_dbm': -55,
      'rssi_status': 'available',
      'rssi_source': 'android_wifi_manager',
      'link_speed_mbps': 200,
      'link_speed_status': 'available',
      'link_speed_source': 'android_wifi_manager',
      'frequency_mhz': 5180,
      'frequency_status': 'available',
      'frequency_source': 'android_wifi_manager',
      'band_ghz': 5.0,
      'band_status': 'available',
      'band_source': 'android_wifi_manager',
      'ssid': 'ne-doit-pas-sortir',
      'bssid': '00:11:22:33:44:55',
    });
    final json = snapshot.toJson();
    expect(json.containsKey('ssid'), isFalse);
    expect(json.containsKey('bssid'), isFalse);
    expect(json['ssid_collected'], isFalse);
    expect(json['bssid_collected'], isFalse);
    expect(json['rssi_dbm'], -55);
  });

  test(
    'un échec de collecte Wi-Fi n’empêche pas d’enregistrer la mesure',
    () async {
      final store = MemoryTokenStore();
      await store.write('test-token');
      Map<String, dynamic>? posted;
      final client = MockClient((request) async {
        if (request.method == 'POST' && request.url.path.endsWith('/tests')) {
          return http.Response(
            '''
{"data":{"id":"3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210","measurement_token":"mct1.payload.sig","server":{"id":"b2e0c1a4-1111-4222-8333-444455556666","base_url":"http://10.0.2.2:8085"}},"meta":{"request_id":"x","demo_mode":true}}
''',
            201,
            headers: {'content-type': 'application/json'},
          );
        }
        if (request.url.path.endsWith('/health') && request.url.port == 8085) {
          return http.Response(
            '{"status":"ok","measurement_server_status":"ok"}',
            200,
            headers: {'content-type': 'application/json'},
          );
        }
        if (request.url.path.endsWith('/config')) {
          return http.Response(
            '{"ping_samples_recommended":2,"download_max_bytes":16,"upload_max_bytes":16,"measurement_server_status":"ok"}',
            200,
            headers: {'content-type': 'application/json'},
          );
        }
        if (request.url.path.contains('/ping')) {
          return http.Response(
            '{"seq":"1","measurement_server_status":"ok"}',
            200,
            headers: {'content-type': 'application/json'},
          );
        }
        if (request.url.path.contains('/download')) {
          return http.Response(
            'abcdefghijklmnop',
            200,
            headers: {'x-measurement-server-status': 'ok'},
          );
        }
        if (request.url.path.endsWith('/upload')) {
          return http.Response(
            '{"bytes_received":16,"measurement_server_status":"ok"}',
            200,
            headers: {'content-type': 'application/json'},
          );
        }
        if (request.method == 'POST' && request.url.path.contains('/results')) {
          posted = jsonDecode(request.body) as Map<String, dynamic>;
          return http.Response(
            '''
{"data":{"id":"3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210","status":"completed","created_at":"2026-12-30T15:00:00Z","is_simulated":false,"server":{"name":"Serveur","base_url":"http://10.0.2.2:8085"},"measurement":{"download_mbps":1.2,"upload_mbps":1.1,"rtt_ms":10,"http_response_time_variation_ms":1.0,"http_response_time_variation_available":true,"packet_loss_available":false,"packet_loss_label":"non disponible"},"wifi":{"available":false,"collection_status":"error","ssid_collected":false}},"meta":{"request_id":"x","demo_mode":true}}
''',
            200,
            headers: {'content-type': 'application/json'},
          );
        }
        if (request.method == 'GET' &&
            request.url.path.contains('/diagnosis')) {
          return http.Response(
            '''
{"data":{"test_session_id":"3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210","diagnostic_status":"inconclusive","conclusion_code":"resultat_insuffisant","conclusion_label":"Résultat insuffisant pour conclure","confidence":0.20,"hypotheses":[],"limitations":[{"code":"wifi_indisponible","label":"Le RSSI n'est pas disponible. Cette absence n'est pas une preuve que le Wi-Fi est correct."}],"recommendations":[{"code":"relancer_test_complet","body":"Relancez un test complet."}],"disclaimer":"Hypothèses, pas une confirmation de panne.","packet_loss_available":false,"packet_loss_label":"non disponible","engine_version":"4.0.0","ruleset_version":"2026-12-30-r2"},"meta":{"request_id":"x","demo_mode":true}}
''',
            200,
            headers: {'content-type': 'application/json'},
          );
        }
        return http.Response('{"error":{"message":"inattendu"}}', 500);
      });

      final api = MeasurementApi(
        client: client,
        apiBaseUrl: 'http://10.0.2.2:8000/api/v1',
        measurementBaseUrl: 'http://10.0.2.2:8085',
        tokenStore: store,
        wifiCollector: _FailingWifiCollector(),
      );
      final result = await api.runRealTest();
      expect(result.packetLossAvailable, isFalse);
      expect(posted, isNotNull);
      expect(posted!['wifi']['ssid_collected'], isFalse);
      expect((posted!['wifi'] as Map).containsKey('ssid'), isFalse);
      expect(posted!['network']['measurement_server_status'], 'ok');
      expect(
        posted!['network']['measurement_server_status_source'],
        'go_measurement_server',
      );
      expect(posted!['network']['packet_loss_available'], isFalse);
      expect(posted!['network']['packet_loss_pct'], isNull);
      expect(posted!['network'].containsKey('jitter_ms'), isFalse);
      expect(
        posted!['network']['http_response_time_variation_available'],
        isTrue,
      );
      expect(result.diagnosis, isNotNull);
      expect(result.diagnosis!.packetLossLabel, 'non disponible');
    },
  );

  testWidgets(
    'l’écran de diagnostic affiche conclusion, confiance et limites',
    (tester) async {
      const diagnosis = DiagnosisResult(
        testSessionId: '3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210',
        diagnosticStatus: 'conclusive',
        conclusionCode: 'degradation_probable_wifi',
        conclusionLabel: 'Dégradation probable du Wi-Fi local',
        confidence: 0.57,
        hypotheses: [
          DiagnosisHypothesis(
            code: 'degradation_probable_wifi',
            label: 'Le signal Wi-Fi observé est faible pendant un débit bas.',
            confidence: 0.57,
          ),
        ],
        limitations: [
          DiagnosisLimitation(
            code: 'perte_de_paquets_non_disponible',
            label: 'La perte de paquets reste non disponible.',
          ),
        ],
        recommendations: [
          DiagnosisRecommendation(
            code: 'wifi_rapprocher_routeur',
            body: 'Rapprochez-vous du routeur, puis relancez un test.',
          ),
        ],
        disclaimer: 'Hypothèses, pas une confirmation de panne. Ce n’est pas une mesure officielle de Moov Africa.',
        packetLossLabel: 'non disponible',
      );

      await tester.pumpWidget(
        const MaterialApp(
          home: Scaffold(body: DiagnosisResultCard(diagnosis: diagnosis)),
        ),
      );

      expect(find.text('Résultat du diagnostic'), findsOneWidget);
      expect(
        find.textContaining('Dégradation probable du Wi-Fi local'),
        findsOneWidget,
      );
      expect(find.textContaining('Confiance : 57 %'), findsOneWidget);
      expect(find.text('Perte de paquets : non disponible'), findsOneWidget);
      expect(find.text('Hypothèses'), findsOneWidget);
      expect(find.text('Limitations'), findsOneWidget);
      expect(find.text('Recommandations'), findsOneWidget);
      expect(
        find.textContaining('pas une confirmation de panne'),
        findsOneWidget,
      );
    },
  );

  testWidgets('le panneau de signalement pre-remplit sans imposer une cause', (
    tester,
  ) async {
    final store = MemoryTokenStore();
    await store.write('test-token');
    final client = MockClient((request) async {
      if (request.method == 'GET' &&
          (request.url.path.endsWith('/reports') ||
              request.url.path.endsWith('/notifications'))) {
        return http.Response(
          '{"data":[],"meta":{"request_id":"x","demo_mode":true}}',
          200,
          headers: {'content-type': 'application/json'},
        );
      }
      if (request.method == 'POST' && request.url.path.endsWith('/reports')) {
        expect(request.body, contains('"category":"wifi"'));
        expect(request.body, isNot(contains('fibre')));
        return http.Response(
          '{"data":{"id":"r1","category":"wifi","status":"en_attente_de_qualification","subscriber_status_label":"En attente de qualification","description":"Je souhaite signaler un probleme de connexion.","disclaimer":"Declaration de l\'abonne. Ce n\'est pas une panne confirmee de Moov Africa.","zone_assignment":"affecte"},"meta":{"request_id":"x","demo_mode":true}}',
          201,
          headers: {'content-type': 'application/json'},
        );
      }
      return http.Response(
        '{"error":{"code":"not_found","message":"introuvable"}}',
        404,
      );
    });

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: ListView(
            children: [
              ReportsPanel(
                reportsApi: ReportsApi(
                  client: client,
                  apiBaseUrl: 'http://10.0.2.2:8000/api/v1',
                  tokenStore: store,
                ),
                sessionId: '3c1a0d8e-2b44-4f0a-9d21-7a6e5c4b3210',
                conclusionCode: 'degradation_probable_wifi',
                conclusionLabel: 'Degradation probable du Wi-Fi local',
                hypotheses: const ['Signal Wi-Fi faible'],
                limitations: const ['Perte de paquets non disponible'],
              ),
            ],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('n\'impose pas une cause'), findsOneWidget);
    await tester.tap(find.text('Signaler depuis ce diagnostic'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Signalement enregistre'), findsOneWidget);
  });
}

class _FailingWifiCollector implements WifiCollector {
  @override
  Future<WifiSnapshot> collect() async {
    throw Exception('wifi indisponible');
  }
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
