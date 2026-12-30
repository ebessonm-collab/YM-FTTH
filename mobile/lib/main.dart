import 'package:material_ui/material_ui.dart';

import 'auth_api.dart';
import 'config.dart';
import 'diagnosis_result_card.dart';
import 'health_api.dart';
import 'measurement_api.dart';
import 'reports_api.dart';
import 'reports_panel.dart';
import 'wifi_info.dart';

void main() {
  runApp(const MoovConnectApp());
}

class MoovConnectApp extends StatelessWidget {
  const MoovConnectApp({
    super.key,
    this.healthApi,
    this.authApi,
    this.measurementApi,
    this.reportsApi,
  });

  final HealthApi? healthApi;
  final AuthApi? authApi;
  final MeasurementApi? measurementApi;
  final ReportsApi? reportsApi;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Moov Connect AI',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF0F4C81)),
        useMaterial3: true,
      ),
      home: SessionGate(
        healthApi: healthApi ?? HealthApi(),
        authApi: authApi ?? AuthApi(),
        measurementApi: measurementApi ?? MeasurementApi(),
        reportsApi: reportsApi ?? ReportsApi(),
      ),
    );
  }
}

class SessionGate extends StatefulWidget {
  const SessionGate({
    super.key,
    required this.healthApi,
    required this.authApi,
    required this.measurementApi,
    required this.reportsApi,
  });

  final HealthApi healthApi;
  final AuthApi authApi;
  final MeasurementApi measurementApi;
  final ReportsApi reportsApi;

  @override
  State<SessionGate> createState() => _SessionGateState();
}

class _SessionGateState extends State<SessionGate> {
  bool _loading = true;
  AuthUser? _user;

  @override
  void initState() {
    super.initState();
    _restore();
  }

  Future<void> _restore() async {
    final user = await widget.authApi.restoreSession();
    if (!mounted) {
      return;
    }
    setState(() {
      _user = user;
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    if (_user == null) {
      return LoginPage(
        authApi: widget.authApi,
        onLoggedIn: (user) => setState(() => _user = user),
      );
    }

    return HomePage(
      healthApi: widget.healthApi,
      authApi: widget.authApi,
      measurementApi: widget.measurementApi,
      reportsApi: widget.reportsApi,
      user: _user!,
      onLoggedOut: () => setState(() => _user = null),
    );
  }
}

class LoginPage extends StatefulWidget {
  const LoginPage({super.key, required this.authApi, required this.onLoggedIn});

  final AuthApi authApi;
  final ValueChanged<AuthUser> onLoggedIn;

  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final _email = TextEditingController(text: 'abonne.demo@example.test');
  final _password = TextEditingController();
  bool _loading = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final user = await widget.authApi.login(
        email: _email.text.trim(),
        password: _password.text,
      );
      widget.onLoggedIn(user);
    } catch (error) {
      setState(() {
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Moov Connect AI — connexion')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          const Card(
            color: Color(0xFFFFF4D6),
            child: Padding(
              padding: EdgeInsets.all(12),
              child: Text(
                'Données de démonstration / simulation. Ce prototype n’est pas une intégration aux systèmes de Moov Africa.',
              ),
            ),
          ),
          const SizedBox(height: 16),
          const Text('Connexion abonné par jeton Bearer Sanctum.'),
          const SizedBox(height: 12),
          TextField(
            controller: _email,
            decoration: const InputDecoration(labelText: 'Adresse e-mail'),
            keyboardType: TextInputType.emailAddress,
          ),
          TextField(
            controller: _password,
            decoration: const InputDecoration(labelText: 'Mot de passe'),
            obscureText: true,
          ),
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(_error!, style: const TextStyle(color: Color(0xFF9B1C1C))),
          ],
          const SizedBox(height: 16),
          FilledButton(
            onPressed: _loading ? null : _submit,
            child: Text(_loading ? 'Connexion…' : 'Se connecter'),
          ),
        ],
      ),
    );
  }
}

class HomePage extends StatefulWidget {
  const HomePage({
    super.key,
    required this.healthApi,
    required this.authApi,
    required this.measurementApi,
    required this.reportsApi,
    required this.user,
    required this.onLoggedOut,
  });

  final HealthApi healthApi;
  final AuthApi authApi;
  final MeasurementApi measurementApi;
  final ReportsApi reportsApi;
  final AuthUser user;
  final VoidCallback onLoggedOut;

  @override
  State<HomePage> createState() => _HomePageState();
}

class _HomePageState extends State<HomePage> {
  bool _loading = true;
  bool _runningTest = false;
  String? _error;
  String? _testError;
  HealthStatus? _health;
  List<TestSessionSummary> _history = const [];
  MeasurementRunResult? _lastRun;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final health = await widget.healthApi.fetchHealth();
      List<TestSessionSummary> history = const [];
      try {
        history = await widget.measurementApi.history();
      } catch (_) {
        history = const [];
      }
      if (!mounted) {
        return;
      }
      setState(() {
        _health = health;
        _history = history;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _health = null;
        _error = error.toString().replaceFirst('Exception: ', '');
        _loading = false;
      });
    }
  }

  Future<void> _runTest() async {
    setState(() {
      _runningTest = true;
      _testError = null;
    });
    try {
      final result = await widget.measurementApi.runRealTest();
      final history = await widget.measurementApi.history();
      if (!mounted) {
        return;
      }
      setState(() {
        _lastRun = result;
        _history = history;
        _runningTest = false;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _testError = error.toString().replaceFirst('Exception: ', '');
        _runningTest = false;
      });
    }
  }

  Future<void> _logout() async {
    await widget.authApi.logout();
    widget.onLoggedOut();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Moov Connect AI'),
        actions: [
          TextButton(onPressed: _logout, child: const Text('Déconnexion')),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            const Card(
              color: Color(0xFFFFF4D6),
              child: Padding(
                padding: EdgeInsets.all(12),
                child: Text(
                  'Données de démonstration / simulation. Un test depuis le téléphone n’est pas une mesure officielle de l’opérateur.',
                ),
              ),
            ),
            const SizedBox(height: 16),
            Text('Connecté : ${widget.user.name} (${widget.user.email})'),
            Text(
              'Compte : ${widget.user.accountKind}${widget.user.isSimulated ? ' — simulé' : ''}',
            ),
            if (!widget.user.emailVerified)
              const Text(
                'Adresse e-mail non vérifiée. Certaines actions resteront bloquées.',
              ),
            const SizedBox(height: 8),
            Text('URL API : ${AppConfig.apiBaseUrl}'),
            Text('URL mesure : ${AppConfig.measurementBaseUrl}'),
            const SizedBox(height: 16),
            if (_loading) const Center(child: CircularProgressIndicator()),
            if (_error != null)
              Text(_error!, style: const TextStyle(color: Color(0xFF9B1C1C))),
            if (_health != null) ...[
              Text('API : ${_health!.status} / ${_health!.version}'),
              Text('PostGIS : ${_health!.postgis}'),
            ],
            const SizedBox(height: 16),
            const Text(
              'Un test mesure le chemin entre ce téléphone et le serveur du prototype. Ce n’est pas une mesure officielle de Moov Africa. Le diagnostic produit des hypothèses, pas une confirmation de panne.',
            ),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: _runningTest ? null : _runTest,
              child: Text(
                _runningTest ? 'Mesure en cours…' : 'Lancer un test réel',
              ),
            ),
            if (_testError != null) ...[
              const SizedBox(height: 8),
              Text(
                _testError!,
                style: const TextStyle(color: Color(0xFF9B1C1C)),
              ),
            ],
            ReportsPanel(
              reportsApi: widget.reportsApi,
              sessionId: _lastRun?.session.id,
              conclusionCode: _lastRun?.diagnosis?.conclusionCode,
              conclusionLabel: _lastRun?.diagnosis?.conclusionLabel,
              hypotheses:
                  _lastRun?.diagnosis?.hypotheses
                      .map((item) => item.label)
                      .toList() ??
                  const [],
              limitations:
                  _lastRun?.diagnosis?.limitations
                      .map((item) => item.label)
                      .toList() ??
                  const [],
            ),
            const SizedBox(height: 16),
            if (_lastRun != null) ...[
              const SizedBox(height: 12),
              Text(
                'Débit descendant : ${_lastRun!.downloadMbps.toStringAsFixed(2)} Mbit/s',
              ),
              Text(
                'Débit montant : ${_lastRun!.uploadMbps.toStringAsFixed(2)} Mbit/s',
              ),
              Text(
                'Latence médiane : ${_lastRun!.rttMs.toStringAsFixed(2)} ms',
              ),
              Text(
                _lastRun!.httpResponseTimeVariationAvailable
                    ? 'Variation du temps de réponse HTTP : ${_lastRun!.httpResponseTimeVariationMs!.toStringAsFixed(2)} ms'
                    : 'Variation du temps de réponse HTTP : non disponible',
              ),
              const Text(
                'Cet indicateur n’est pas un jitter réseau au sens strict.',
              ),
              const Text('Perte de paquets : non disponible'),
              Text(_wifiSummary(_lastRun!.wifi)),
              if (_lastRun!.diagnosis != null) ...[
                const SizedBox(height: 16),
                DiagnosisResultCard(diagnosis: _lastRun!.diagnosis!),
              ] else ...[
                const SizedBox(height: 8),
                const Text(
                  'Le diagnostic n’a pas pu être affiché. La mesure reste enregistrée.',
                ),
              ],
            ],
            const SizedBox(height: 16),
            const Text('Historique de vos tests'),
            if (_history.isEmpty)
              const Text('Aucun test enregistré pour le moment.'),
            ..._history.map(
              (item) => ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text('${item.status} — ${item.createdAt}'),
                subtitle: Text(
                  item.downloadMbps == null
                      ? 'Résultat en attente'
                      : 'Desc. ${item.downloadMbps!.toStringAsFixed(2)} Mbit/s · '
                            'Mont. ${item.uploadMbps?.toStringAsFixed(2) ?? 'n/d'} Mbit/s · '
                            'RTT ${item.rttMs?.toStringAsFixed(2) ?? 'n/d'} ms · '
                            'Perte : non disponible'
                            '${item.wifiRssiDbm == null ? '' : ' · RSSI ${item.wifiRssiDbm} dBm'}',
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  String _wifiSummary(WifiSnapshot wifi) {
    if (!wifi.available) {
      return 'Wi-Fi : ${wifi.collectionStatus}';
    }
    final parts = <String>[
      'état ${wifi.connectionState}',
      if (wifi.rssiStatus == 'available' && wifi.rssiDbm != null)
        'RSSI ${wifi.rssiDbm} dBm',
      if (wifi.linkSpeedStatus == 'available' && wifi.linkSpeedMbps != null)
        'liaison ${wifi.linkSpeedMbps} Mbit/s',
      if (wifi.bandStatus == 'available' && wifi.bandGhz != null)
        'bande ${wifi.bandGhz} GHz',
    ];
    return 'Wi-Fi : ${parts.join(' · ')}';
  }
}
