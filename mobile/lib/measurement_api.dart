import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

import 'config.dart';
import 'token_store.dart';
import 'wifi_info.dart';

class TestSessionSummary {
  const TestSessionSummary({
    required this.id,
    required this.status,
    required this.createdAt,
    required this.serverName,
    required this.serverBaseUrl,
    required this.isSimulated,
    this.downloadMbps,
    this.uploadMbps,
    this.rttMs,
    this.httpResponseTimeVariationMs,
    this.httpResponseTimeVariationAvailable = false,
    this.packetLossAvailable = false,
    this.packetLossLabel,
    this.wifiAvailable = false,
    this.wifiCollectionStatus,
    this.wifiRssiDbm,
    this.wifiLinkSpeedMbps,
    this.wifiBandGhz,
    this.wifiConnectionState,
  });

  final String id;
  final String status;
  final String createdAt;
  final String serverName;
  final String serverBaseUrl;
  final bool isSimulated;
  final double? downloadMbps;
  final double? uploadMbps;
  final double? rttMs;
  final double? httpResponseTimeVariationMs;
  final bool httpResponseTimeVariationAvailable;
  final bool packetLossAvailable;
  final String? packetLossLabel;
  final bool wifiAvailable;
  final String? wifiCollectionStatus;
  final int? wifiRssiDbm;
  final int? wifiLinkSpeedMbps;
  final double? wifiBandGhz;
  final String? wifiConnectionState;
}

class DiagnosisHypothesis {
  const DiagnosisHypothesis({
    required this.code,
    required this.label,
    required this.confidence,
  });

  final String code;
  final String label;
  final double confidence;
}

class DiagnosisLimitation {
  const DiagnosisLimitation({required this.code, required this.label});

  final String code;
  final String label;
}

class DiagnosisRecommendation {
  const DiagnosisRecommendation({required this.code, required this.body});

  final String code;
  final String body;
}

class DiagnosisResult {
  const DiagnosisResult({
    required this.testSessionId,
    required this.diagnosticStatus,
    required this.conclusionCode,
    required this.conclusionLabel,
    required this.confidence,
    required this.hypotheses,
    required this.limitations,
    required this.recommendations,
    required this.disclaimer,
    required this.packetLossLabel,
    this.engineVersion,
    this.rulesetVersion,
  });

  final String testSessionId;
  final String diagnosticStatus;
  final String conclusionCode;
  final String conclusionLabel;
  final double confidence;
  final List<DiagnosisHypothesis> hypotheses;
  final List<DiagnosisLimitation> limitations;
  final List<DiagnosisRecommendation> recommendations;
  final String disclaimer;
  final String packetLossLabel;
  final String? engineVersion;
  final String? rulesetVersion;
}

class MeasurementRunResult {
  const MeasurementRunResult({
    required this.session,
    required this.downloadMbps,
    required this.uploadMbps,
    required this.rttMs,
    required this.httpResponseTimeVariationAvailable,
    required this.packetLossAvailable,
    required this.wifi,
    this.httpResponseTimeVariationMs,
    this.diagnosis,
  });

  final TestSessionSummary session;
  final double downloadMbps;
  final double uploadMbps;
  final double rttMs;
  final bool httpResponseTimeVariationAvailable;
  final double? httpResponseTimeVariationMs;
  final bool packetLossAvailable;
  final WifiSnapshot wifi;
  final DiagnosisResult? diagnosis;
}

class MeasurementApi {
  MeasurementApi({
    http.Client? client,
    String? apiBaseUrl,
    String? measurementBaseUrl,
    TokenStore? tokenStore,
    WifiCollector? wifiCollector,
  }) : _client = client ?? http.Client(),
       _apiBaseUrl = apiBaseUrl ?? AppConfig.apiBaseUrl,
       _measurementBaseUrl = measurementBaseUrl ?? AppConfig.measurementBaseUrl,
       _tokenStore = tokenStore ?? SecureTokenStore(),
       _wifiCollector = wifiCollector ?? AndroidWifiCollector();

  final http.Client _client;
  final String _apiBaseUrl;
  final String _measurementBaseUrl;
  final TokenStore _tokenStore;
  final WifiCollector _wifiCollector;

  Future<List<TestSessionSummary>> history() async {
    final token = await _requireUserToken();
    final data = await _apiGet('/tests', token);
    if (data is! List) {
      throw Exception('Historique illisible.');
    }
    return data
        .whereType<Map<String, dynamic>>()
        .map(_summaryFrom)
        .toList(growable: false);
  }

  Future<DiagnosisResult> diagnosis(String sessionId) async {
    final token = await _requireUserToken();
    final data = await _apiGet('/tests/$sessionId/diagnosis', token);
    if (data is! Map<String, dynamic>) {
      throw Exception('Diagnostic illisible.');
    }
    return _diagnosisFrom(data);
  }

  Future<MeasurementRunResult> runRealTest() async {
    final userToken = await _requireUserToken();
    final created = await _apiPost('/tests', {}, userToken);
    if (created is! Map<String, dynamic>) {
      throw Exception('Session de test illisible.');
    }

    final sessionId = '${created['id']}';
    final measurementToken = created['measurement_token'];
    final server = created['server'];
    if (measurementToken is! String || measurementToken.isEmpty) {
      throw Exception('Jeton de mesure absent.');
    }
    if (server is! Map<String, dynamic>) {
      throw Exception('Serveur de mesure absent.');
    }

    final serverId = '${server['id']}';
    final baseUrl = _resolveMeasurementUrl('${server['base_url'] ?? ''}');
    final startedAt = DateTime.now().toUtc();

    final observedStatuses = <String>[];
    try {
      final health = await _client.get(
        Uri.parse('$baseUrl/health'),
        headers: {'Accept': 'application/json'},
      );
      final healthJson = jsonDecode(health.body);
      if (health.statusCode >= 400 || healthJson is! Map<String, dynamic>) {
        observedStatuses.add('unavailable');
      } else {
        observedStatuses.add(
          _explicitServerStatus(healthJson['measurement_server_status']),
        );
      }
    } catch (_) {
      observedStatuses.add('unavailable');
    }

    final config = await _measureGetJson(baseUrl, '/config', measurementToken);
    observedStatuses.add(
      _explicitServerStatus(config['measurement_server_status']),
    );
    final pingSamples = (config['ping_samples_recommended'] is int)
        ? config['ping_samples_recommended'] as int
        : 10;
    final downloadMax = (config['download_max_bytes'] is num)
        ? (config['download_max_bytes'] as num).toInt()
        : 8 * 1024 * 1024;
    final uploadMax = (config['upload_max_bytes'] is num)
        ? (config['upload_max_bytes'] as num).toInt()
        : 2 * 1024 * 1024;

    final rtts = <double>[];
    for (var i = 0; i < pingSamples; i++) {
      final sw = Stopwatch()..start();
      final ping = await _measureGetJson(
        baseUrl,
        '/ping?seq=$i',
        measurementToken,
      );
      observedStatuses.add(
        _explicitServerStatus(ping['measurement_server_status']),
      );
      sw.stop();
      rtts.add(sw.elapsedMicroseconds / 1000.0);
    }
    if (rtts.isEmpty) {
      throw Exception('Aucun échantillon de latence n’a pu être mesuré.');
    }
    final variation = _httpResponseTimeVariationFrom(List<double>.from(rtts));
    final ordered = List<double>.from(rtts)..sort();
    final rttMs = ordered[ordered.length ~/ 2];
    WifiSnapshot wifi;
    try {
      wifi = await _wifiCollector.collect();
    } catch (_) {
      wifi = WifiSnapshot.unavailable('error');
    }

    final downloadBytesTarget = min(downloadMax, 8 * 1024 * 1024);
    final downloadWatch = Stopwatch()..start();
    final downloadResult = await _download(
      baseUrl,
      measurementToken,
      downloadBytesTarget,
    );
    final downloaded = downloadResult.bytes;
    observedStatuses.add(downloadResult.serverStatus);
    downloadWatch.stop();
    if (downloaded <= 0 || downloadWatch.elapsedMicroseconds <= 0) {
      throw Exception(
        'Le téléchargement de mesure n’a transféré aucune donnée.',
      );
    }
    final downloadMbps =
        (downloaded * 8) /
        (downloadWatch.elapsedMicroseconds / 1000000.0) /
        1000000.0;

    final uploadBytesTarget = min(uploadMax, 2 * 1024 * 1024);
    final uploadBody = Uint8List(uploadBytesTarget);
    final uploadWatch = Stopwatch()..start();
    final uploadResult = await _upload(baseUrl, measurementToken, uploadBody);
    final uploaded = uploadResult.bytes;
    observedStatuses.add(uploadResult.serverStatus);
    final measurementServerStatus = _aggregateServerStatus(observedStatuses);
    uploadWatch.stop();
    if (uploaded <= 0 || uploadWatch.elapsedMicroseconds <= 0) {
      throw Exception('L’envoi de mesure n’a transféré aucune donnée.');
    }
    final uploadMbps =
        (uploaded * 8) /
        (uploadWatch.elapsedMicroseconds / 1000000.0) /
        1000000.0;

    final finishedAt = DateTime.now().toUtc();
    final stored = await _apiPost('/tests/$sessionId/results', {
      'started_at': startedAt.toIso8601String(),
      'finished_at': finishedAt.toIso8601String(),
      'server_id': serverId,
      'measurement_token': measurementToken,
      'network': {
        'download_mbps': double.parse(downloadMbps.toStringAsFixed(2)),
        'upload_mbps': double.parse(uploadMbps.toStringAsFixed(2)),
        'rtt_ms': double.parse(rttMs.toStringAsFixed(2)),
        'http_response_time_variation_ms': variation == null
            ? null
            : double.parse(variation.toStringAsFixed(2)),
        'http_response_time_variation_available': variation != null,
        'packet_loss_pct': null,
        'packet_loss_available': false,
        'packet_loss_unavailable_reason':
            'http_tcp_cannot_establish_packet_loss',
        'server_response_quality': measurementServerStatus,
        'measurement_server_status': measurementServerStatus,
        'measurement_server_status_source': 'go_measurement_server',
      },
      'wifi': wifi.toJson(),
      'conditions': {
        'connection_type': wifi.connectionState == 'connected'
            ? 'wifi'
            : 'unknown',
        'app_version': '0.3.1',
      },
    }, userToken);

    if (stored is! Map<String, dynamic>) {
      throw Exception('Résultat enregistré illisible.');
    }

    DiagnosisResult? diagnosis;
    try {
      diagnosis = await this.diagnosis(sessionId);
    } catch (_) {
      diagnosis = stored['diagnosis'] is Map<String, dynamic>
          ? _diagnosisFrom(stored['diagnosis'] as Map<String, dynamic>)
          : null;
    }

    return MeasurementRunResult(
      session: _summaryFrom(stored),
      downloadMbps: downloadMbps,
      uploadMbps: uploadMbps,
      rttMs: rttMs,
      httpResponseTimeVariationAvailable: variation != null,
      httpResponseTimeVariationMs: variation,
      packetLossAvailable: false,
      wifi: wifi,
      diagnosis: diagnosis,
    );
  }

  DiagnosisResult _diagnosisFrom(Map<String, dynamic> raw) {
    final hypotheses = (raw['hypotheses'] is List)
        ? (raw['hypotheses'] as List)
              .whereType<Map<String, dynamic>>()
              .map(
                (item) => DiagnosisHypothesis(
                  code: '${item['code'] ?? ''}',
                  label: '${item['label'] ?? ''}',
                  confidence: _asDouble(item['confidence']) ?? 0,
                ),
              )
              .toList(growable: false)
        : const <DiagnosisHypothesis>[];
    final limitations = (raw['limitations'] is List)
        ? (raw['limitations'] as List)
              .whereType<Map<String, dynamic>>()
              .map(
                (item) => DiagnosisLimitation(
                  code: '${item['code'] ?? ''}',
                  label: '${item['label'] ?? ''}',
                ),
              )
              .toList(growable: false)
        : const <DiagnosisLimitation>[];
    final recommendations = (raw['recommendations'] is List)
        ? (raw['recommendations'] as List)
              .whereType<Map<String, dynamic>>()
              .map(
                (item) => DiagnosisRecommendation(
                  code: '${item['code'] ?? ''}',
                  body: '${item['body'] ?? ''}',
                ),
              )
              .toList(growable: false)
        : const <DiagnosisRecommendation>[];

    return DiagnosisResult(
      testSessionId: '${raw['test_session_id'] ?? ''}',
      diagnosticStatus: '${raw['diagnostic_status'] ?? ''}',
      conclusionCode: '${raw['conclusion_code'] ?? ''}',
      conclusionLabel:
          '${raw['conclusion_label'] ?? raw['conclusion_code'] ?? ''}',
      confidence: _asDouble(raw['confidence']) ?? 0,
      hypotheses: hypotheses,
      limitations: limitations,
      recommendations: recommendations,
      disclaimer: '${raw['disclaimer'] ?? ''}',
      packetLossLabel: '${raw['packet_loss_label'] ?? 'non disponible'}',
      engineVersion: raw['engine_version'] as String?,
      rulesetVersion: raw['ruleset_version'] as String?,
    );
  }

  double? _httpResponseTimeVariationFrom(List<double> rtts) {
    if (rtts.length < 2) {
      return null;
    }
    var total = 0.0;
    for (var i = 1; i < rtts.length; i++) {
      total += (rtts[i] - rtts[i - 1]).abs();
    }
    return total / (rtts.length - 1);
  }

  String _resolveMeasurementUrl(String announced) {
    if (_measurementBaseUrl.isNotEmpty) {
      return _measurementBaseUrl.replaceAll(RegExp(r'/$'), '');
    }
    return announced.replaceAll(RegExp(r'/$'), '');
  }

  Future<({int bytes, String serverStatus})> _download(
    String baseUrl,
    String token,
    int bytes,
  ) async {
    final request = http.Request(
      'GET',
      Uri.parse('$baseUrl/download?bytes=$bytes'),
    );
    request.headers['Authorization'] = 'Bearer $token';
    final streamed = await _client.send(request);
    if (streamed.statusCode >= 400) {
      throw Exception(
        'Téléchargement de mesure refusé (${streamed.statusCode}).',
      );
    }
    var received = 0;
    await for (final chunk in streamed.stream) {
      received += chunk.length;
    }
    return (
      bytes: received,
      serverStatus: _explicitServerStatus(
        streamed.headers['x-measurement-server-status'],
      ),
    );
  }

  Future<({int bytes, String serverStatus})> _upload(
    String baseUrl,
    String token,
    Uint8List body,
  ) async {
    final response = await _client.post(
      Uri.parse('$baseUrl/upload'),
      headers: {
        'Authorization': 'Bearer $token',
        'Content-Type': 'application/octet-stream',
      },
      body: body,
    );
    if (response.statusCode >= 400) {
      throw Exception('Envoi de mesure refusé (${response.statusCode}).');
    }
    final decoded = jsonDecode(response.body);
    final received =
        decoded is Map<String, dynamic> && decoded['bytes_received'] is num
        ? (decoded['bytes_received'] as num).toInt()
        : body.length;
    final status = decoded is Map<String, dynamic>
        ? decoded['measurement_server_status']
        : null;
    return (bytes: received, serverStatus: _explicitServerStatus(status));
  }

  String _explicitServerStatus(dynamic value) {
    if (value == 'ok' || value == 'degraded' || value == 'unavailable') {
      return value as String;
    }
    return 'unknown';
  }

  String _aggregateServerStatus(List<String> statuses) {
    if (statuses.isEmpty) {
      return 'unknown';
    }
    if (statuses.contains('unavailable')) {
      return 'unavailable';
    }
    if (statuses.contains('unknown')) {
      return 'unknown';
    }
    if (statuses.contains('degraded')) {
      return 'degraded';
    }
    if (statuses.every((status) => status == 'ok')) {
      return 'ok';
    }
    return 'unknown';
  }

  Future<Map<String, dynamic>> _measureGetJson(
    String baseUrl,
    String path,
    String token,
  ) async {
    final response = await _client.get(
      Uri.parse('$baseUrl$path'),
      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
    );
    final decoded = jsonDecode(response.body);
    if (decoded is! Map<String, dynamic>) {
      throw Exception('Réponse du serveur de mesure illisible.');
    }
    if (response.statusCode >= 400) {
      final error = decoded['error'];
      if (error is Map<String, dynamic>) {
        throw Exception(error['message'] ?? 'Serveur de mesure indisponible.');
      }
      throw Exception('Serveur de mesure indisponible.');
    }
    return decoded;
  }

  Future<dynamic> _apiGet(String path, String token) async {
    final response = await _client.get(
      Uri.parse('$_apiBaseUrl$path'),
      headers: _apiHeaders(token),
    );
    return _decodeApi(response);
  }

  Future<dynamic> _apiPost(
    String path,
    Map<String, dynamic> body,
    String token,
  ) async {
    final response = await _client.post(
      Uri.parse('$_apiBaseUrl$path'),
      headers: _apiHeaders(token),
      body: jsonEncode(body),
    );
    return _decodeApi(response);
  }

  Map<String, String> _apiHeaders(String token) {
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'Authorization': 'Bearer $token',
    };
  }

  dynamic _decodeApi(http.Response response) {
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

  Future<String> _requireUserToken() async {
    final token = await _tokenStore.read();
    if (token == null || token.isEmpty) {
      throw Exception('Authentification requise.');
    }
    return token;
  }

  TestSessionSummary _summaryFrom(Map<String, dynamic> raw) {
    final server = raw['server'];
    final measurement = raw['measurement'];
    final wifi = raw['wifi'];
    return TestSessionSummary(
      id: '${raw['id']}',
      status: '${raw['status'] ?? ''}',
      createdAt: '${raw['created_at'] ?? ''}',
      serverName: server is Map<String, dynamic>
          ? '${server['name'] ?? ''}'
          : '',
      serverBaseUrl: server is Map<String, dynamic>
          ? '${server['base_url'] ?? ''}'
          : '',
      isSimulated: raw['is_simulated'] == true,
      downloadMbps: measurement is Map<String, dynamic>
          ? _asDouble(measurement['download_mbps'])
          : null,
      uploadMbps: measurement is Map<String, dynamic>
          ? _asDouble(measurement['upload_mbps'])
          : null,
      rttMs: measurement is Map<String, dynamic>
          ? _asDouble(measurement['rtt_ms'])
          : null,
      httpResponseTimeVariationMs: measurement is Map<String, dynamic>
          ? _asDouble(
              measurement['http_response_time_variation_ms'] ??
                  measurement['jitter_ms'],
            )
          : null,
      httpResponseTimeVariationAvailable:
          measurement is Map<String, dynamic> &&
          (measurement['http_response_time_variation_available'] == true ||
              measurement['jitter_available'] == true),
      packetLossAvailable: false,
      packetLossLabel: 'non disponible',
      wifiAvailable: wifi is Map<String, dynamic> && wifi['available'] == true,
      wifiCollectionStatus: wifi is Map<String, dynamic>
          ? wifi['collection_status'] as String?
          : null,
      wifiRssiDbm: wifi is Map<String, dynamic>
          ? _asInt(wifi['rssi_dbm'])
          : null,
      wifiLinkSpeedMbps: wifi is Map<String, dynamic>
          ? _asInt(wifi['link_speed_mbps'])
          : null,
      wifiBandGhz: wifi is Map<String, dynamic>
          ? _asDouble(wifi['band_ghz'])
          : null,
      wifiConnectionState: wifi is Map<String, dynamic>
          ? wifi['connection_state'] as String?
          : null,
    );
  }

  int? _asInt(dynamic value) {
    if (value is int) {
      return value;
    }
    if (value is num) {
      return value.toInt();
    }
    return null;
  }

  double? _asDouble(dynamic value) {
    if (value is num) {
      return value.toDouble();
    }
    return null;
  }
}
