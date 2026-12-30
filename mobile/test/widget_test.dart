import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:moov_connect_ai/health_api.dart';
import 'package:moov_connect_ai/main.dart';

void main() {
  testWidgets('affiche le socle et l’état de l’API simulée de test', (tester) async {
    final client = MockClient((request) async {
      expect(request.url.path, '/api/v1/health');
      return http.Response(
        '''
        {
          "data": {
            "status": "ok",
            "service": "moov-connect-ai-api",
            "version": "0.1.0",
            "database": "ok",
            "postgis": "ok"
          },
          "meta": {
            "request_id": "mobile-test-id",
            "demo_mode": true
          }
        }
        ''',
        200,
        headers: {'content-type': 'application/json'},
      );
    });

    await tester.pumpWidget(
      MoovConnectApp(
        healthApi: HealthApi(
          client: client,
          baseUrl: 'http://10.0.2.2:8000/api/v1',
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Moov Connect AI — socle'), findsOneWidget);
    expect(find.textContaining('Données de démonstration / simulation'), findsOneWidget);
    expect(find.text('moov-connect-ai-api'), findsOneWidget);
    expect(find.text('ok'), findsWidgets);
  });
}
