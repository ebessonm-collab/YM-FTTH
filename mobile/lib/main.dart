import 'package:material_ui/material_ui.dart';

import 'config.dart';
import 'health_api.dart';

void main() {
  runApp(const MoovConnectApp());
}

class MoovConnectApp extends StatelessWidget {
  const MoovConnectApp({super.key, this.healthApi});

  final HealthApi? healthApi;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Moov Connect AI',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF0F4C81)),
        useMaterial3: true,
      ),
      home: SocleHealthPage(healthApi: healthApi ?? HealthApi()),
    );
  }
}

class SocleHealthPage extends StatefulWidget {
  const SocleHealthPage({super.key, required this.healthApi});

  final HealthApi healthApi;

  @override
  State<SocleHealthPage> createState() => _SocleHealthPageState();
}

class _SocleHealthPageState extends State<SocleHealthPage> {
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Moov Connect AI — socle'),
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
                  'Données de démonstration / simulation. Ce prototype n’est pas une intégration aux systèmes de Moov Africa. Un test depuis le téléphone n’est pas une mesure officielle de l’opérateur.',
                ),
              ),
            ),
            const SizedBox(height: 16),
            const Text(
              'Phase 1 — vérification de communication avec l’API Laravel.',
            ),
            const SizedBox(height: 8),
            Text('URL configurée : ${AppConfig.apiBaseUrl}'),
            const SizedBox(height: 16),
            if (_loading) const Center(child: CircularProgressIndicator()),
            if (_error != null)
              Text(
                _error!,
                style: const TextStyle(color: Color(0xFF9B1C1C)),
              ),
            if (_health != null) ...[
              _row('Statut', _health!.status),
              _row('Service', _health!.service),
              _row('Version', _health!.version),
              _row('Base PostgreSQL', _health!.database),
              _row('PostGIS', _health!.postgis),
              _row('Mode démonstration', _health!.demoMode ? 'oui' : 'non'),
              _row('Identifiant de requête', _health!.requestId),
            ],
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _loading ? null : _load,
              child: const Text('Actualiser l’état'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _row(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 160, child: Text(label)),
          Expanded(child: Text(value)),
        ],
      ),
    );
  }
}
