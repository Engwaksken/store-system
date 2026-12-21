import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:store_system/app.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/core/util/website.dart';
import 'package:store_system/core/widgets/charts.dart';
import 'package:store_system/core/widgets/common.dart';
import 'package:store_system/features/reports/domain/report_models.dart';

import '../helpers.dart';

Future<void> _signIn(WidgetTester tester, {String email = 'brian@kemmy.test', List<Uri>? opened}) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
      retry: (_, _) => null,
      overrides: [
        ...fakeOverrides(backend: FakeBackend()),
        if (opened != null) openLinkProvider.overrideWithValue((uri) async => (opened..add(uri)).isNotEmpty),
      ],
      child: const StoreSystemApp(),
    ),
  );
  await tester.pumpAndSettle();
  await tester.enterText(find.byKey(const Key('login-email')), email);
  await tester.enterText(find.byKey(const Key('login-password')), FakeBackend.password);
  await tester.ensureVisible(find.byKey(const Key('login-submit')));
  await tester.tap(find.byKey(const Key('login-submit')));
  await tester.pumpAndSettle();
}

Future<void> _openReports(WidgetTester tester) async {
  GoRouter.of(tester.element(find.byType(Scaffold).first)).push('/reports');
  await tester.pumpAndSettle();
}

void main() {
  test('report table parses columns, cards and percentages', () {
    final r = ReportTable.fromJson(FakeBackend().debugProjectCostReport());
    expect(r.columns.map((c) => c.kind).toList(), [
      ColumnKind.text,
      ColumnKind.text,
      ColumnKind.badge,
      ...List.filled(6, ColumnKind.money),
      ColumnKind.percent,
      ColumnKind.badge,
    ]);
    expect(r.rows, hasLength(3));
    expect(r.card.figures, [3, 6, 7, 9]);
    expect(r.chart!.format, ValueFormat.percent);
    expect(percentText(110.6), '110.6%');
    expect(percentText(100), '100%');
    expect(r.totals[3], '245000000.00');
  });

  testWidgets('a manager opens Project budget vs cost from Reports and filters it to one project', (tester) async {
    final opened = <Uri>[];
    await _signIn(tester, opened: opened);
    await _openReports(tester);

    await tester.scrollUntilVisible(
      find.text('Project budget vs cost'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.text('Project budget vs cost'));
    await tester.pumpAndSettle();

    expect(find.text('Budget used'), findsOneWidget);
    expect(find.text('3 rows'), findsOneWidget);
    expect(find.byType(ChartCard), findsOneWidget);
    await tester.scrollUntilVisible(
      find.widgetWithText(StatusBadge, 'OVER'),
      300,
      scrollable: find.byType(Scrollable).last,
    );
    expect(find.text('Ntinda Office Block'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.byType(DropdownButtonFormField<int?>),
      -300,
      scrollable: find.byType(Scrollable).last,
    );

    await tester.tap(find.byType(DropdownButtonFormField<int?>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('PRJ-003 · Mukono Warehouse').last);
    await tester.pumpAndSettle();
    expect(find.text('1 row'), findsOneWidget);
    expect(find.text('Ntinda Office Block'), findsNothing);

    await tester.tap(find.byTooltip('More'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Full report on the web'));
    await tester.pumpAndSettle();
    expect(opened.single.path, '/reports/project-cost');
  });

  testWidgets('people without finance access do not see the finance report', (tester) async {
    await _signIn(tester, email: 'engineer@kemmy.test');
    await _openReports(tester);
    expect(find.text('Detailed reports'), findsNothing);
    expect(find.text('Project budget vs cost'), findsNothing);
  });
}
