import 'dart:convert';

import 'package:http/http.dart' as http;

import 'config.dart';
import 'token_store.dart';

class ReportSummary {
  const ReportSummary({
    required this.id,
    required this.category,
    required this.status,
    required this.statusLabel,
    required this.description,
    required this.disclaimer,
    required this.zoneAssignment,
    this.zoneNotice,
    this.testSessionId,
    this.history = const [],
    this.comments = const [],
    this.diagnosisSnapshot,
  });

  final String id;
  final String category;
  final String status;
  final String statusLabel;
  final String description;
  final String disclaimer;
  final String zoneAssignment;
  final String? zoneNotice;
  final String? testSessionId;
  final List<Map<String, dynamic>> history;
  final List<Map<String, dynamic>> comments;
  final Map<String, dynamic>? diagnosisSnapshot;
}

class InAppNotice {
  const InAppNotice({
    required this.id,
    required this.title,
    required this.body,
    required this.read,
  });

  final String id;
  final String title;
  final String body;
  final bool read;
}

class ReportsApi {
  ReportsApi({http.Client? client, String? apiBaseUrl, TokenStore? tokenStore})
    : _client = client ?? http.Client(),
      _apiBaseUrl = apiBaseUrl ?? AppConfig.apiBaseUrl,
      _tokenStore = tokenStore ?? SecureTokenStore();

  final http.Client _client;
  final String _apiBaseUrl;
  final TokenStore _tokenStore;

  Future<List<ReportSummary>> list() async {
    final data = await _get('/reports');
    if (data is! List) {
      return const [];
    }
    return data
        .whereType<Map<String, dynamic>>()
        .map(_from)
        .toList(growable: false);
  }

  Future<ReportSummary> show(String id) async {
    final data = await _get('/reports/$id');
    return _from(data as Map<String, dynamic>);
  }

  Future<ReportSummary> create({
    required String category,
    required String description,
    String? testSessionId,
  }) async {
    final data = await _post('/reports', {
      'category': category,
      'description': description,
      'test_session_id': ?testSessionId,
    });
    return _from(data as Map<String, dynamic>);
  }

  Future<ReportSummary> reopen(String id) async {
    final data = await _post('/reports/$id/reopen', {});
    return _from(data as Map<String, dynamic>);
  }

  Future<void> feedback(String sessionId, String rating) async {
    await _post('/tests/$sessionId/feedback', {'rating': rating});
  }

  Future<List<InAppNotice>> notifications() async {
    final data = await _get('/notifications');
    if (data is! List) {
      return const [];
    }
    return data
        .whereType<Map<String, dynamic>>()
        .map((item) {
          return InAppNotice(
            id: '${item['id']}',
            title: '${item['title'] ?? ''}',
            body: '${item['body'] ?? ''}',
            read: item['read_at'] != null,
          );
        })
        .toList(growable: false);
  }

  Future<dynamic> _get(String path) async {
    final token = await _requireToken();
    final response = await _client.get(
      Uri.parse('$_apiBaseUrl$path'),
      headers: _headers(token),
    );
    return _decode(response);
  }

  Future<dynamic> _post(String path, Map<String, dynamic> body) async {
    final token = await _requireToken();
    final response = await _client.post(
      Uri.parse('$_apiBaseUrl$path'),
      headers: _headers(token),
      body: jsonEncode(body),
    );
    return _decode(response);
  }

  Map<String, String> _headers(String token) {
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'Authorization': 'Bearer $token',
    };
  }

  dynamic _decode(http.Response response) {
    final decoded = jsonDecode(response.body);
    if (decoded is! Map<String, dynamic>) {
      throw Exception('Réponse API illisible.');
    }
    if (response.statusCode >= 400 &&
        decoded['error'] is Map<String, dynamic>) {
      final error = decoded['error'] as Map<String, dynamic>;
      throw Exception(error['message'] ?? 'Appel API impossible.');
    }
    return decoded['data'];
  }

  Future<String> _requireToken() async {
    final token = await _tokenStore.read();
    if (token == null || token.isEmpty) {
      throw Exception('Authentification requise.');
    }
    return token;
  }

  ReportSummary _from(Map<String, dynamic> raw) {
    return ReportSummary(
      id: '${raw['id']}',
      category: '${raw['category'] ?? ''}',
      status: '${raw['status'] ?? ''}',
      statusLabel: '${raw['subscriber_status_label'] ?? raw['status'] ?? ''}',
      description: '${raw['description'] ?? ''}',
      disclaimer:
          '${raw['disclaimer'] ?? 'Déclaration de l\'abonné. Ce n\'est pas une panne confirmée de Moov Africa.'}',
      zoneAssignment: '${raw['zone_assignment'] ?? ''}',
      zoneNotice: raw['zone_notice'] as String?,
      testSessionId: raw['test_session_id'] as String?,
      history:
          (raw['history'] as List?)
              ?.whereType<Map<String, dynamic>>()
              .toList() ??
          const [],
      comments:
          (raw['comments'] as List?)
              ?.whereType<Map<String, dynamic>>()
              .toList() ??
          const [],
      diagnosisSnapshot: raw['diagnosis_snapshot'] is Map<String, dynamic>
          ? raw['diagnosis_snapshot'] as Map<String, dynamic>
          : null,
    );
  }
}

String suggestedCategory(String? conclusionCode) {
  return switch (conclusionCode) {
    'degradation_probable_wifi' => 'wifi',
    'degradation_probable_connexion' => 'debit_faible',
    'latence_anormale' => 'latence',
    _ => 'autre',
  };
}
