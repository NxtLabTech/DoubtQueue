import 'package:doubtqueue/models/doubt.dart';
import 'package:doubtqueue/models/session.dart';
import 'package:doubtqueue/screens/join_queue_screen.dart';
import 'package:doubtqueue/screens/mentor_screen.dart';
import 'package:doubtqueue/screens/my_doubt_screen.dart';
import 'package:doubtqueue/screens/session_list_screen.dart';
import 'package:doubtqueue/theme/app_theme.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'fake_backend.dart';

Future<void> pumpScreen(
  WidgetTester tester,
  Widget screen, {
  Size size = const Size(360, 2000),
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);

  await tester.pumpWidget(MaterialApp(theme: buildAppTheme(), home: screen));
  await tester.pumpAndSettle();
  expect(tester.takeException(), isNull);
}

Future<void> expectTapTargetsPass(WidgetTester tester) async {
  await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
  await expectLater(tester, meetsGuideline(iOSTapTargetGuideline));
}

Future<void> checkOnPlatforms(
  WidgetTester tester,
  Future<void> Function() body,
) async {
  for (final platform in [TargetPlatform.android, TargetPlatform.macOS]) {
    debugDefaultTargetPlatformOverride = platform;
    try {
      await body();
      await tester.pumpWidget(const SizedBox());
    } finally {
      debugDefaultTargetPlatformOverride = null;
    }
  }
}

void main() {
  testWidgets('session list meets tap target guidelines', (tester) async {
    final handle = tester.ensureSemantics();
    try {
      await checkOnPlatforms(tester, () async {
        final backend = FakeBackend(
          sessions: [
            FakeBackend.openSession(1, 'PHP Basics Doubt Session'),
            FakeBackend.openSession(
              2,
              'Flutter Layout Session',
              mentor: 'Arjun',
              createdAt: '2026-01-02 10:00:00',
            ),
          ],
        )..failRequests = true;
        backend.addDoubt(1, 'Asha');

        await pumpScreen(tester, SessionListScreen(api: backend.api));
        await expectTapTargetsPass(tester);

        backend.failRequests = false;
        await tester.tap(find.text('Try again'));
        await tester.pumpAndSettle();

        await tester.enterText(find.byType(TextField), 'PHP');
        await tester.pumpAndSettle();
        await expectTapTargetsPass(tester);

        backend.failRequests = true;
        await tester.tap(find.byTooltip('Refresh'));
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        await expectTapTargetsPass(tester);

        // Also verify empty state Refresh button passes.
        await tester.pumpWidget(const SizedBox());
        await pumpScreen(
          tester,
          SessionListScreen(api: FakeBackend(sessions: []).api),
        );
        await expectTapTargetsPass(tester);
      });
    } finally {
      handle.dispose();
    }
  });

  testWidgets('join queue form meets tap target guidelines', (tester) async {
    final handle = tester.ensureSemantics();
    try {
      await checkOnPlatforms(tester, () async {
        final backend = FakeBackend();
        final session = Session.fromJson({
          ...backend.sessions.first,
          'waiting_count': 1,
        });

        await pumpScreen(
          tester,
          JoinQueueScreen(api: backend.api, session: session),
        );
        await expectTapTargetsPass(tester);
      });
    } finally {
      handle.dispose();
    }
  });

  testWidgets('my doubt screen meets tap target guidelines', (tester) async {
    final handle = tester.ensureSemantics();
    try {
      await checkOnPlatforms(tester, () async {
        final backend = FakeBackend();
        final mine = backend.addDoubt(1, 'Asha');
        final doubt = Doubt.fromJson({...mine, 'position': 1});

        await pumpScreen(tester, MyDoubtScreen(api: backend.api, doubt: doubt));
        await expectTapTargetsPass(tester);

        backend.failRequests = true;
        await tester.tap(find.byTooltip('Refresh'));
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        await expectTapTargetsPass(tester);

        // Also verify empty state Refresh button passes.
        await tester.pumpWidget(const SizedBox());
        await pumpScreen(
          tester,
          SessionListScreen(api: FakeBackend(sessions: []).api),
        );
        await expectTapTargetsPass(tester);

        await tester.pumpWidget(const SizedBox());
      });
    } finally {
      handle.dispose();
    }
  });

  testWidgets(
    'mentor dashboard with a session selected meets tap target guidelines',
    (tester) async {
      final handle = tester.ensureSemantics();
      try {
        await checkOnPlatforms(tester, () async {
          final backend = FakeBackend();
          backend.addDoubt(1, 'Asha');
          backend.addDoubt(1, 'Ben');

          await pumpScreen(
            tester,
            MentorScreen(api: backend.api),
            size: const Size(360, 3000),
          );

          await tester.tap(find.byType(DropdownButton<int>));
          await tester.pumpAndSettle();
          await tester.tap(
            find.textContaining('PHP Basics Doubt Session (Priya)').last,
          );
          await tester.pumpAndSettle();
          await expectTapTargetsPass(tester);

          await tester.tap(find.text('Take next student'));
          await tester.pumpAndSettle();
          await expectTapTargetsPass(tester);
        });
      } finally {
        handle.dispose();
      }
    },
  );
}
