import 'dart:convert';

import 'package:http/http.dart' as http;

import 'config.dart';

class HealthStatus {
  const HealthStatus({
    required this.status,
    required this.service,
    required this.version,
    required this.database,
    required this.postgis,
    required this.requestId,
    required this.demoMode,
  });

  final String status;
  final String service;
  final String version;
  final String database;
  final String postgis;
  final String requestId;
  final bool demoMode;
}

class HealthApi {
  HealthApi({http.Client? client, String? baseUrl})
    : _client = client ?? http.Client(),
      _baseUrl = baseUrl ?? AppConfig.apiBaseUrl;

  final http.Client _client;
  final String _baseUrl;

  Future<HealthStatus> fetchHealth() async {
    final uri = Uri.parse('$_baseUrl/health');
    final response = await _client.get(
      uri,
      headers: const {'Accept': 'application/json'},
    );

    final decoded = jsonDecode(response.body);
    if (decoded is! Map<String, dynamic>) {
      throw Exception('Réponse API illisible.');
    }

    if (response.statusCode >= 400 &&
        decoded['error'] is Map<String, dynamic>) {
      final error = decoded['error'] as Map<String, dynamic>;
      throw Exception(
        error['message'] ?? 'Impossible de joindre l’API de socle.',
      );
    }

    final data = decoded['data'];
    final meta = decoded['meta'];
    if (data is! Map<String, dynamic> || meta is! Map<String, dynamic>) {
      throw Exception('Réponse API incomplète.');
    }

    return HealthStatus(
      status: '${data['status'] ?? 'inconnu'}',
      service: '${data['service'] ?? 'inconnu'}',
      version: '${data['version'] ?? 'inconnu'}',
      database: '${data['database'] ?? 'inconnu'}',
      postgis: '${data['postgis'] ?? 'inconnu'}',
      requestId: '${meta['request_id'] ?? ''}',
      demoMode: meta['demo_mode'] == true,
    );
  }
}
