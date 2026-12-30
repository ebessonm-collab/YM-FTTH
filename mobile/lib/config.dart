class AppConfig {
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  static const String measurementBaseUrl = String.fromEnvironment(
    'MEASUREMENT_BASE_URL',
    defaultValue: 'http://10.0.2.2:8085',
  );

  static const bool demoMode = bool.fromEnvironment(
    'DEMO_MODE',
    defaultValue: true,
  );
}
