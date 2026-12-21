import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:store_system/app.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/core/util/share.dart';
import 'package:store_system/core/util/website.dart';
import 'package:store_system/core/widgets/charts.dart';
import 'package:store_system/core/widgets/common.dart';
import 'package:store_system/core/widgets/pdf_viewer_screen.dart';
import 'package:store_system/features/reports/domain/report_models.dart';
import 'package:store_system/features/stock/presentation/item_detail_screen.dart';

import '../helpers.dart';

Future<void> _signIn(
  WidgetTester tester, {
  String email = 'brian@kemmy.test',
  List<Uri>? opened,
  List<(String, String, String)>? shared,
  List<(String, int, String)>? saved,
}) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
      retry: (_, _) => null,
      overrides: [
        ...fakeOverrides(backend: FakeBackend()),
        if (opened != null) openLinkProvider.overrideWithValue((uri) async => (opened..add(uri)).isNotEmpty),
        if (shared != null)
          shareFileProvider.overrideWithValue((path, mime, subject) async => shared.add((path, mime, subject))),
        if (saved != null) ...[
          saveFileProvider.overrideWithValue(
            (name, bytes, mime) async => (saved..add((name, bytes.length, mime))).isNotEmpty,
          ),
          // No PDF renderer in tests: show the size instead of the pages, and say there are two pages.
          pdfPagesProvider.overrideWithValue((bytes, onPage) {
            WidgetsBinding.instance.addPostFrameCallback((_) => onPage(1, 2));
            return Text('PDF of ${bytes.length} bytes');
          }),
        ],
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
    await tester.ensureVisible(find.text('Project budget vs cost'));
    await tester.pumpAndSettle();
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

  testWidgets('people without finance access see stock reports but not the finance report', (tester) async {
    await _signIn(tester, email: 'engineer@kemmy.test');
    await _openReports(tester);
    await tester.scrollUntilVisible(find.text('Stock summary'), 300, scrollable: find.byType(Scrollable).first);
    expect(find.text('Detailed reports'), findsOneWidget);
    expect(find.text('Project budget vs cost'), findsNothing);
  });

  testWidgets('stock summary filters by store, opens an item, and shares its PDF', (tester) async {
    final temp = Directory.systemTemp.createTempSync('report_share');
    addTearDown(() {
      try {
        temp.deleteSync(recursive: true);
      } on FileSystemException {
        // Windows may still hold the file; the system cleans its temp folder.
      }
    });
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      const MethodChannel('plugins.flutter.io/path_provider'),
      (call) async => temp.path,
    );
    final shared = <(String, String, String)>[];
    await _signIn(tester, shared: shared);
    GoRouter.of(tester.element(find.byType(Scaffold).first)).push('/reports/stock');
    await tester.pumpAndSettle();

    expect(find.text('Stock summary'), findsWidgets);
    expect(find.byKey(const ValueKey('report-project')), findsNothing);
    expect(find.byKey(const ValueKey('report-period')), findsNothing);
    await tester.tap(find.byKey(const ValueKey('report-store')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('KIRA · Kira Site Store').last);
    await tester.pumpAndSettle();

    // Share PDF downloads the file with the chosen store and hands it to the share sheet.
    await tester.tap(find.byTooltip('More'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Share PDF'));
    // The fake server's delay runs on test time, the file write on real time: let both move on.
    for (var i = 0; i < 40 && shared.isEmpty; i++) {
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 25)));
      await tester.pump(const Duration(milliseconds: 100));
    }
    await tester.pumpAndSettle();
    expect(shared.single.$2, 'application/pdf');
    expect(shared.single.$3, 'Stock summary');
    expect(File(shared.single.$1).existsSync(), isTrue);

    // Each row opens its item.
    await tester.scrollUntilVisible(find.text('Cement 42.5R'), 300, scrollable: find.byType(Scrollable).last);
    await tester.ensureVisible(find.text('Cement 42.5R'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cement 42.5R'));
    await tester.pumpAndSettle();
    expect(find.byType(ItemDetailScreen), findsOneWidget);
  });

  testWidgets('the branded PDF opens inside the app, with Save and Share', (tester) async {
    final temp = Directory.systemTemp.createTempSync('report_pdf');
    addTearDown(() {
      try {
        temp.deleteSync(recursive: true);
      } on FileSystemException {
        // Windows may still hold the file; the system cleans its temp folder.
      }
    });
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      const MethodChannel('plugins.flutter.io/path_provider'),
      (call) async => temp.path,
    );
    final shared = <(String, String, String)>[];
    final saved = <(String, int, String)>[];
    await _signIn(tester, shared: shared, saved: saved);
    GoRouter.of(tester.element(find.byType(Scaffold).first)).push('/reports/stock');
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('View PDF'));
    // The fake server's delay runs on test time, the file write on real time: let both move on.
    for (var i = 0; i < 40 && find.byType(PdfViewerScreen).evaluate().isEmpty; i++) {
      await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 25)));
      await tester.pump(const Duration(milliseconds: 100));
    }
    await tester.pumpAndSettle();
    expect(find.byType(PdfViewerScreen), findsOneWidget);
    expect(find.textContaining('PDF of '), findsOneWidget);
    expect(find.text('Page 1 of 2'), findsOneWidget);

    await tester.tap(find.byTooltip('Save'));
    await tester.pumpAndSettle();
    expect(saved.single.$1, endsWith('.pdf'));
    expect(saved.single.$2, greaterThan(0));
    expect(saved.single.$3, 'application/pdf');
    expect(find.textContaining('Saved '), findsOneWidget);

    await tester.tap(find.byTooltip('Share'));
    await tester.pumpAndSettle();
    expect(shared.single.$2, 'application/pdf');
    expect(shared.single.$3, 'Stock summary');
  });
}
