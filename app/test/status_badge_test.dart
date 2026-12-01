import 'package:doubtqueue/theme/app_theme.dart';
import 'package:doubtqueue/widgets/status_badge.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ExpectedStyle {
  const _ExpectedStyle({
    required this.status,
    required this.label,
    required this.icon,
    required this.accent,
    required this.background,
    required this.text,
  });

  final String status;
  final String label;
  final IconData icon;
  final Color accent;
  final Color background;
  final Color text;
}

final _supportedStatuses = <_ExpectedStyle>[
  _ExpectedStyle(
    status: 'WAITING',
    label: 'Waiting',
    icon: Icons.hourglass_top,
    accent: Colors.blueGrey.shade600,
    background: Colors.blueGrey.shade50,
    text: Colors.blueGrey.shade800,
  ),
  _ExpectedStyle(
    status: 'IN_PROGRESS',
    label: 'In progress',
    icon: Icons.play_circle_outline,
    accent: Colors.amber.shade800,
    background: Colors.amber.shade50,
    text: const Color(0xFF6B4500),
  ),
  _ExpectedStyle(
    status: 'SOLVED',
    label: 'Solved',
    icon: Icons.check_circle_outline,
    accent: Colors.green.shade600,
    background: Colors.green.shade50,
    text: Colors.green.shade900,
  ),
  _ExpectedStyle(
    status: 'SKIPPED',
    label: 'Skipped',
    icon: Icons.skip_next,
    accent: Colors.grey.shade600,
    background: Colors.grey.shade200,
    text: Colors.grey.shade800,
  ),
  _ExpectedStyle(
    status: 'CLOSED',
    label: 'Closed',
    icon: Icons.lock_outline,
    accent: Colors.red.shade600,
    background: Colors.red.shade50,
    text: Colors.red.shade900,
  ),
  _ExpectedStyle(
    status: 'OPEN',
    label: 'Open',
    icon: Icons.radio_button_checked,
    accent: Colors.teal.shade600,
    background: Colors.teal.shade50,
    text: Colors.teal.shade900,
  ),
];

Future<void> pumpBadge(
  WidgetTester tester,
  String status, {
  ThemeData? theme,
}) async {
  await tester.pumpWidget(
    MaterialApp(
      theme: theme ?? buildAppTheme(),
      home: Scaffold(
        body: Center(child: StatusBadge(status: status)),
      ),
    ),
  );
}

void expectFallbackStyle(StatusStyle style, String expectedLabel) {
  expect(style.label, expectedLabel);
  expect(style.icon, Icons.help_outline);
  expect(style.accent, Colors.grey.shade600);
  expect(style.background, Colors.grey.shade200);
  expect(style.text, Colors.grey.shade800);
}

void expectBadgeAppearance(
  WidgetTester tester,
  Finder badgeFinder, {
  required String label,
  required IconData icon,
  required Color background,
  required Color textColor,
}) {
  final container = tester.widget<Container>(
    find.descendant(of: badgeFinder, matching: find.byType(Container)),
  );
  final decoration = container.decoration! as BoxDecoration;
  expect(
    container.padding,
    const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
  );
  expect(decoration.color, background);
  expect(decoration.borderRadius, BorderRadius.circular(20));

  final row = tester.widget<Row>(
    find.descendant(of: badgeFinder, matching: find.byType(Row)),
  );
  expect(row.mainAxisSize, MainAxisSize.min);

  final iconWidget = tester.widget<Icon>(
    find.descendant(of: badgeFinder, matching: find.byType(Icon)),
  );
  expect(iconWidget.icon, icon);
  expect(iconWidget.size, 16);
  expect(iconWidget.color, textColor);

  final textWidget = tester.widget<Text>(
    find.descendant(of: badgeFinder, matching: find.byType(Text)),
  );
  expect(textWidget.data, label);
  expect(textWidget.style?.color, textColor);
  expect(textWidget.style?.fontWeight, FontWeight.w600);
}

void main() {
  group('statusStyleFor', () {
    for (final expected in _supportedStatuses) {
      test('returns expected style for ${expected.status}', () {
        final style = statusStyleFor(expected.status);

        expect(style.label, expected.label);
        expect(style.icon, expected.icon);
        expect(style.accent, expected.accent);
        expect(style.background, expected.background);
        expect(style.text, expected.text);
      });
    }

    test('uses distinct labels, icons, and colors for supported statuses', () {
      final styles = _supportedStatuses
          .map((s) => statusStyleFor(s.status))
          .toList();

      expect(
        styles.map((s) => s.label).toSet(),
        hasLength(_supportedStatuses.length),
      );
      expect(
        styles.map((s) => s.icon).toSet(),
        hasLength(_supportedStatuses.length),
      );
      expect(
        styles.map((s) => s.accent).toSet(),
        hasLength(_supportedStatuses.length),
      );
      expect(
        styles.map((s) => s.background).toSet(),
        hasLength(_supportedStatuses.length),
      );
      expect(
        styles.map((s) => s.text).toSet(),
        hasLength(_supportedStatuses.length),
      );
    });

    test('falls back to default grey style for unknown status', () {
      expectFallbackStyle(statusStyleFor('PAUSED'), 'PAUSED');
      expectFallbackStyle(statusStyleFor('CANCELLED'), 'CANCELLED');
    });

    test('treats status matching as case-sensitive', () {
      expectFallbackStyle(statusStyleFor('open'), 'open');
      expectFallbackStyle(statusStyleFor('waiting'), 'waiting');
    });

    test('falls back when status has extra whitespace or is empty', () {
      expectFallbackStyle(statusStyleFor(' OPEN '), ' OPEN ');
      expectFallbackStyle(statusStyleFor(''), '');
    });
  });

  group('StatusBadge', () {
    for (final expected in _supportedStatuses) {
      testWidgets(
        'renders ${expected.status} with expected text, icon, and colors',
        (tester) async {
          await pumpBadge(tester, expected.status);

          expect(tester.takeException(), isNull);
          final badgeFinder = find.byType(StatusBadge);
          expect(badgeFinder, findsOneWidget);
          expect(
            find.descendant(of: badgeFinder, matching: find.byType(Icon)),
            findsOneWidget,
          );
          expect(
            find.descendant(of: badgeFinder, matching: find.byType(Text)),
            findsOneWidget,
          );
          expect(find.text(expected.label), findsOneWidget);
          expect(find.byIcon(expected.icon), findsOneWidget);

          expectBadgeAppearance(
            tester,
            badgeFinder,
            label: expected.label,
            icon: expected.icon,
            background: expected.background,
            textColor: expected.text,
          );
        },
      );
    }

    testWidgets('renders distinct UI for different statuses', (tester) async {
      await tester.pumpWidget(
        MaterialApp(
          theme: buildAppTheme(),
          home: const Scaffold(
            body: Column(
              children: [
                StatusBadge(status: 'OPEN'),
                StatusBadge(status: 'CLOSED'),
                StatusBadge(status: 'WAITING'),
                StatusBadge(status: 'IN_PROGRESS'),
              ],
            ),
          ),
        ),
      );

      final openBadge = find.widgetWithText(StatusBadge, 'Open');
      final closedBadge = find.widgetWithText(StatusBadge, 'Closed');
      final waitingBadge = find.widgetWithText(StatusBadge, 'Waiting');
      final inProgressBadge = find.widgetWithText(StatusBadge, 'In progress');

      expectBadgeAppearance(
        tester,
        openBadge,
        label: 'Open',
        icon: Icons.radio_button_checked,
        background: Colors.teal.shade50,
        textColor: Colors.teal.shade900,
      );
      expectBadgeAppearance(
        tester,
        closedBadge,
        label: 'Closed',
        icon: Icons.lock_outline,
        background: Colors.red.shade50,
        textColor: Colors.red.shade900,
      );
      expectBadgeAppearance(
        tester,
        waitingBadge,
        label: 'Waiting',
        icon: Icons.hourglass_top,
        background: Colors.blueGrey.shade50,
        textColor: Colors.blueGrey.shade800,
      );
      expectBadgeAppearance(
        tester,
        inProgressBadge,
        label: 'In progress',
        icon: Icons.play_circle_outline,
        background: Colors.amber.shade50,
        textColor: const Color(0xFF6B4500),
      );
    });

    testWidgets('renders unknown status using raw text and fallback styling', (
      tester,
    ) async {
      await pumpBadge(tester, 'PAUSED');

      expect(tester.takeException(), isNull);
      final badgeFinder = find.byType(StatusBadge);
      expect(
        find.descendant(of: badgeFinder, matching: find.byType(Icon)),
        findsOneWidget,
      );
      expect(
        find.descendant(of: badgeFinder, matching: find.byType(Text)),
        findsOneWidget,
      );
      expectBadgeAppearance(
        tester,
        badgeFinder,
        label: 'PAUSED',
        icon: Icons.help_outline,
        background: Colors.grey.shade200,
        textColor: Colors.grey.shade800,
      );
    });

    testWidgets('renders lowercase status using fallback styling', (
      tester,
    ) async {
      await pumpBadge(tester, 'solved');

      expect(tester.takeException(), isNull);
      expectBadgeAppearance(
        tester,
        find.byType(StatusBadge),
        label: 'solved',
        icon: Icons.help_outline,
        background: Colors.grey.shade200,
        textColor: Colors.grey.shade800,
      );
    });

    testWidgets('renders empty status without throwing', (tester) async {
      await pumpBadge(tester, '');

      expect(tester.takeException(), isNull);
      expectBadgeAppearance(
        tester,
        find.byType(StatusBadge),
        label: '',
        icon: Icons.help_outline,
        background: Colors.grey.shade200,
        textColor: Colors.grey.shade800,
      );
    });

    testWidgets('renders cleanly with default MaterialApp theme', (
      tester,
    ) async {
      await pumpBadge(tester, 'SOLVED', theme: ThemeData());

      expect(tester.takeException(), isNull);
      expectBadgeAppearance(
        tester,
        find.byType(StatusBadge),
        label: 'Solved',
        icon: Icons.check_circle_outline,
        background: Colors.green.shade50,
        textColor: Colors.green.shade900,
      );
    });
  });
}
