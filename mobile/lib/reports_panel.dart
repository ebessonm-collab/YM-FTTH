import 'package:material_ui/material_ui.dart';

import 'reports_api.dart';

class ReportsPanel extends StatefulWidget {
  const ReportsPanel({
    super.key,
    required this.reportsApi,
    this.sessionId,
    this.conclusionCode,
    this.conclusionLabel,
    this.hypotheses = const [],
    this.limitations = const [],
  });

  final ReportsApi reportsApi;
  final String? sessionId;
  final String? conclusionCode;
  final String? conclusionLabel;
  final List<String> hypotheses;
  final List<String> limitations;

  @override
  State<ReportsPanel> createState() => _ReportsPanelState();
}

class _ReportsPanelState extends State<ReportsPanel> {
  final _description = TextEditingController();
  String _category = 'autre';
  String? _error;
  String? _notice;
  List<ReportSummary> _reports = const [];
  List<InAppNotice> _notifications = const [];
  ReportSummary? _selected;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _category = suggestedCategory(widget.conclusionCode);
    _reload();
  }

  @override
  void didUpdateWidget(covariant ReportsPanel oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.conclusionCode != widget.conclusionCode) {
      _category = suggestedCategory(widget.conclusionCode);
    }
  }

  @override
  void dispose() {
    _description.dispose();
    super.dispose();
  }

  Future<void> _reload() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final reports = await widget.reportsApi.list();
      final notifications = await widget.reportsApi.notifications();
      if (!mounted) {
        return;
      }
      setState(() {
        _reports = reports;
        _notifications = notifications;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _error = error.toString().replaceFirst('Exception: ', '');
        _loading = false;
      });
    }
  }

  Future<void> _create({required bool fromDiagnosis}) async {
    setState(() {
      _error = null;
      _notice = null;
    });
    try {
      final created = await widget.reportsApi.create(
        category: _category,
        description: _description.text.trim().isEmpty
            ? 'Je souhaite signaler un probleme de connexion.'
            : _description.text.trim(),
        testSessionId: fromDiagnosis ? widget.sessionId : null,
      );
      _description.clear();
      await _reload();
      if (!mounted) {
        return;
      }
      setState(() {
        _selected = created;
        _notice =
            created.zoneNotice ??
            'Signalement enregistre. Ce n\'est pas une panne confirmee.';
      });
    } catch (error) {
      setState(() {
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _open(String id) async {
    try {
      final detail = await widget.reportsApi.show(id);
      if (!mounted) {
        return;
      }
      setState(() => _selected = detail);
    } catch (error) {
      setState(() {
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _reopen() async {
    final current = _selected;
    if (current == null) {
      return;
    }
    try {
      final updated = await widget.reportsApi.reopen(current.id);
      await _reload();
      if (!mounted) {
        return;
      }
      setState(() => _selected = updated);
    } catch (error) {
      setState(() {
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _feedback(String rating) async {
    final sessionId = widget.sessionId;
    if (sessionId == null) {
      return;
    }
    try {
      await widget.reportsApi.feedback(sessionId, rating);
      if (!mounted) {
        return;
      }
      setState(
        () => _notice = 'Retour enregistre. Il ne reentraine pas le moteur.',
      );
    } catch (error) {
      setState(() {
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text(
          'Signalements',
          style: TextStyle(fontWeight: FontWeight.bold),
        ),
        const Text(
          'Declaration de l\'abonne. Ce n\'est pas une panne confirmee de Moov Africa.',
        ),
        if (widget.sessionId != null) ...[
          const SizedBox(height: 8),
          Text(
            'Conclusion du diagnostic : ${widget.conclusionLabel ?? 'non disponible'}',
          ),
          if (widget.hypotheses.isNotEmpty)
            Text('Hypotheses : ${widget.hypotheses.join(' · ')}'),
          if (widget.limitations.isNotEmpty)
            Text('Limites : ${widget.limitations.join(' · ')}'),
          const Text('La categorie proposee n\'impose pas une cause.'),
          Wrap(
            spacing: 8,
            children: [
              OutlinedButton(
                onPressed: () => _feedback('utile'),
                child: const Text('Diagnostic utile'),
              ),
              OutlinedButton(
                onPressed: () => _feedback('partiel'),
                child: const Text('Diagnostic partiel'),
              ),
              OutlinedButton(
                onPressed: () => _feedback('pas_utile'),
                child: const Text('Diagnostic pas utile'),
              ),
            ],
          ),
        ],
        DropdownButton<String>(
          value: _category,
          items: const [
            DropdownMenuItem(
              value: 'debit_faible',
              child: Text('Debit faible'),
            ),
            DropdownMenuItem(value: 'latence', child: Text('Latence')),
            DropdownMenuItem(value: 'wifi', child: Text('Wi-Fi')),
            DropdownMenuItem(
              value: 'coupures_ressenties',
              child: Text('Coupures ressenties'),
            ),
            DropdownMenuItem(value: 'autre', child: Text('Autre')),
          ],
          onChanged: (value) {
            if (value != null) {
              setState(() => _category = value);
            }
          },
        ),
        TextField(
          controller: _description,
          decoration: const InputDecoration(
            labelText: 'Description du probleme',
          ),
          maxLines: 3,
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          children: [
            FilledButton(
              onPressed: () => _create(fromDiagnosis: false),
              child: const Text('Creer un signalement manuel'),
            ),
            if (widget.sessionId != null)
              FilledButton(
                onPressed: () => _create(fromDiagnosis: true),
                child: const Text('Signaler depuis ce diagnostic'),
              ),
          ],
        ),
        if (_notice != null) Text(_notice!),
        if (_error != null)
          Text(_error!, style: const TextStyle(color: Color(0xFF9B1C1C))),
        if (_loading) const LinearProgressIndicator(),
        const SizedBox(height: 12),
        const Text('Mes signalements'),
        if (_reports.isEmpty) const Text('Aucun signalement pour le moment.'),
        ..._reports.map(
          (item) => ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text('${item.statusLabel} — ${item.category}'),
            subtitle: Text(item.description),
            onTap: () => _open(item.id),
          ),
        ),
        if (_selected != null) ...[
          const Divider(),
          Text(_selected!.disclaimer),
          if (_selected!.zoneNotice != null) Text(_selected!.zoneNotice!),
          Text('Statut : ${_selected!.statusLabel}'),
          if (_selected!.diagnosisSnapshot != null)
            Text(
              'Diagnostic associe : ${_selected!.diagnosisSnapshot!['conclusion_label'] ?? _selected!.diagnosisSnapshot!['conclusion_code'] ?? ''}',
            ),
          const Text('Historique visible'),
          ..._selected!.history.map(
            (event) => Text(
              '${event['event_type']} ${event['from_status'] ?? ''} → ${event['to_status'] ?? ''}',
            ),
          ),
          if (_selected!.status == 'resolu')
            OutlinedButton(
              onPressed: _reopen,
              child: const Text('Rouvrir ce signalement'),
            ),
        ],
        const SizedBox(height: 12),
        const Text('Notifications in-app'),
        if (_notifications.isEmpty) const Text('Aucune notification.'),
        ..._notifications.map(
          (item) => ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(item.title),
            subtitle: Text(item.body),
          ),
        ),
      ],
    );
  }
}
