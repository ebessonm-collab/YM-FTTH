import 'package:material_ui/material_ui.dart';

import 'auth_api.dart';
import 'config.dart';
import 'health_api.dart';

void main() {
  runApp(const MoovConnectApp());
}

class MoovConnectApp extends StatelessWidget {
  const MoovConnectApp({super.key, this.healthApi, this.authApi});

  final HealthApi? healthApi;
  final AuthApi? authApi;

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
      ),
    );
  }
}

class SessionGate extends StatefulWidget {
  const SessionGate({
    super.key,
    required this.healthApi,
    required this.authApi,
  });

  final HealthApi healthApi;
  final AuthApi authApi;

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
    required this.user,
    required this.onLoggedOut,
  });

  final HealthApi healthApi;
  final AuthApi authApi;
  final AuthUser user;
  final VoidCallback onLoggedOut;

  @override
  State<HomePage> createState() => _HomePageState();
}

class _HomePageState extends State<HomePage> {
  bool _loading = true;
  String? _error;
  HealthStatus? _health;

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
      if (!mounted) {
        return;
      }
      setState(() {
        _health = health;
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
            Text('URL configurée : ${AppConfig.apiBaseUrl}'),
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
              'Les mesures réseau et le diagnostic arriveront dans les phases suivantes.',
            ),
          ],
        ),
      ),
    );
  }
}
