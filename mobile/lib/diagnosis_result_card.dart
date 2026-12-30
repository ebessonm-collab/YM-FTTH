import 'package:material_ui/material_ui.dart';

import 'measurement_api.dart';

class DiagnosisResultCard extends StatelessWidget {
  const DiagnosisResultCard({super.key, required this.diagnosis});

  final DiagnosisResult diagnosis;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Résultat du diagnostic',
              style: TextStyle(fontWeight: FontWeight.bold),
            ),
            const SizedBox(height: 8),
            Text('Conclusion : ${diagnosis.conclusionLabel}'),
            Text('Statut : ${diagnosis.diagnosticStatus}'),
            Text(
              'Confiance : ${(diagnosis.confidence * 100).toStringAsFixed(0)} %',
            ),
            Text('Perte de paquets : ${diagnosis.packetLossLabel}'),
            if (diagnosis.hypotheses.isNotEmpty) ...[
              const SizedBox(height: 8),
              const Text('Hypothèses'),
              ...diagnosis.hypotheses.map(
                (item) => Text(
                  '• ${item.label} (${(item.confidence * 100).toStringAsFixed(0)} %)',
                ),
              ),
            ],
            if (diagnosis.limitations.isNotEmpty) ...[
              const SizedBox(height: 8),
              const Text('Limitations'),
              ...diagnosis.limitations.map((item) => Text('• ${item.label}')),
            ],
            if (diagnosis.recommendations.isNotEmpty) ...[
              const SizedBox(height: 8),
              const Text('Recommandations'),
              ...diagnosis.recommendations.map(
                (item) => Text('• ${item.body}'),
              ),
            ],
            const SizedBox(height: 8),
            Text(diagnosis.disclaimer),
          ],
        ),
      ),
    );
  }
}
