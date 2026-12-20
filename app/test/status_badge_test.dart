import 'package:doubtqueue/widgets/status_badge.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const statuses = {
    'WAITING': 'Waiting',
    'IN_PROGRESS': 'In progress',
    'SOLVED': 'Solved',
    'SKIPPED': 'Skipped',
    'CLOSED': 'Closed',
    'OPEN': 'Open',
  };

  for (final entry in statuses.entries) {
    testWidgets('shows ${entry.value} for ${entry.key}', (tester) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(body: StatusBadge(status: entry.key)),
        ),
      );

      expect(find.text(entry.value), findsOneWidget);
    });
  }
}
