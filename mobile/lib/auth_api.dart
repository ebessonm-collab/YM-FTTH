import 'dart:convert';

import 'package:http/http.dart' as http;

import 'config.dart';
import 'token_store.dart';

class AuthUser {
  const AuthUser({
    required this.id,
    required this.name,
    required this.email,
    required this.accountKind,
    required this.roles,
    required this.emailVerified,
    required this.isSimulated,
  });

  final int id;
  final String name;
  final String email;
  final String accountKind;
  final List<String> roles;
  final bool emailVerified;
  final bool isSimulated;
}

class AuthApi {
  AuthApi({http.Client? client, String? baseUrl, TokenStore? tokenStore})
    : _client = client ?? http.Client(),
      _baseUrl = baseUrl ?? AppConfig.apiBaseUrl,
      _tokenStore = tokenStore ?? SecureTokenStore();

  final http.Client _client;
  final String _baseUrl;
  final TokenStore _tokenStore;

  Future<AuthUser> login({
    required String email,
    required String password,
  }) async {
    final payload = await _post('/auth/login', {
      'email': email,
      'password': password,
      'device_name': 'flutter-android',
      'client': 'mobile',
    });

    final token = payload['token'];
    if (token is! String || token.isEmpty) {
      throw Exception('Jeton de connexion absent.');
    }
    await _tokenStore.write(token);
    return _userFrom(payload['user']);
  }

  Future<AuthUser> register({
    required String name,
    required String email,
    required String password,
  }) async {
    final payload = await _post('/auth/register', {
      'name': name,
      'email': email,
      'password': password,
      'password_confirmation': password,
      'consent_terms': true,
      'device_name': 'flutter-android',
      'client': 'mobile',
    });

    final token = payload['token'];
    if (token is! String || token.isEmpty) {
      throw Exception('Jeton d\'inscription absent.');
    }
    await _tokenStore.write(token);
    return _userFrom(payload['user']);
  }

  Future<AuthUser?> restoreSession() async {
    final token = await _tokenStore.read();
    if (token == null || token.isEmpty) {
      return null;
    }

    try {
      final payload = await _get('/auth/me', token: token);
      return _userFrom(payload);
    } catch (_) {
      await _tokenStore.clear();
      return null;
    }
  }

  Future<void> logout() async {
    final token = await _tokenStore.read();
    if (token != null) {
      try {
        await _post('/auth/logout', {}, token: token);
      } catch (_) {
        // La session locale est effacée même si l'API est injoignable.
      }
    }
    await _tokenStore.clear();
  }

  Future<Map<String, dynamic>> _get(String path, {String? token}) async {
    final response = await _client.get(
      Uri.parse('$_baseUrl$path'),
      headers: _headers(token),
    );
    return _decodeData(response);
  }

  Future<Map<String, dynamic>> _post(
    String path,
    Map<String, dynamic> body, {
    String? token,
  }) async {
    final response = await _client.post(
      Uri.parse('$_baseUrl$path'),
      headers: _headers(token),
      body: jsonEncode(body),
    );
    return _decodeData(response);
  }

  Map<String, String> _headers(String? token) {
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    };
  }

  Map<String, dynamic> _decodeData(http.Response response) {
    final decoded = jsonDecode(response.body);
    if (decoded is! Map<String, dynamic>) {
      throw Exception('Réponse API illisible.');
    }
    if (response.statusCode >= 400 &&
        decoded['error'] is Map<String, dynamic>) {
      final error = decoded['error'] as Map<String, dynamic>;
      throw Exception(error['message'] ?? 'Authentification impossible.');
    }
    final data = decoded['data'];
    if (data is! Map<String, dynamic>) {
      throw Exception('Réponse API incomplète.');
    }
    return data;
  }

  AuthUser _userFrom(dynamic raw) {
    if (raw is! Map<String, dynamic>) {
      throw Exception('Profil utilisateur incomplet.');
    }
    final roles = raw['roles'];
    return AuthUser(
      id: raw['id'] is int ? raw['id'] as int : int.parse('${raw['id']}'),
      name: '${raw['name'] ?? ''}',
      email: '${raw['email'] ?? ''}',
      accountKind: '${raw['account_kind'] ?? 'standard'}',
      roles: roles is List ? roles.map((role) => '$role').toList() : const [],
      emailVerified: raw['email_verified'] == true,
      isSimulated: raw['is_simulated'] == true,
    );
  }
}
