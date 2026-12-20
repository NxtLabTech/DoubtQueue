import 'package:doubtqueue/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('filled and outlined buttons meet the 48px minimum', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: buildAppTheme(),
        home: const Scaffold(
          body: Column(
            children: [
              FilledButton(onPressed: null, child: Text('Filled')),
              OutlinedButton(onPressed: null, child: Text('Outlined')),
              TextButton(onPressed: null, child: Text('Text')),
              IconButton(
                onPressed: null,
                tooltip: 'Refresh',
                icon: Icon(Icons.refresh),
              ),
            ],
          ),
        ),
      ),
    );

    for (final finder in [
      find.byType(FilledButton),
      find.byType(OutlinedButton),
      find.byType(TextButton),
      find.byType(IconButton),
    ]) {
      final size = tester.getSize(finder);
      expect(size.height, greaterThanOrEqualTo(48));
    }
  });
}
