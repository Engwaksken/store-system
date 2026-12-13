import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:store_system/app.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/core/util/website.dart';
import 'package:store_system/core/widgets/charts.dart';
import 'package:store_system/core/widgets/collapsible.dart';
import 'package:store_system/core/widgets/paged_list_view.dart';
import 'package:store_system/features/stock/presentation/item_widgets.dart';

import '../helpers.dart';

Future<void> _signIn(
  WidgetTester tester, {
  String email = 'brian@kemmy.test',
  Size size = const Size(1080, 2400),
  Future<bool> Function(Uri)? openLink,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(ProviderScope(
    retry: (_, _) => null,
    overrides: [
      ...fakeOverrides(backend: FakeBackend()),
      if (openLink != null) openLinkProvider.overrideWithValue(openLink),
    ],
    child: const StoreSystemApp(),
  ));
  await tester.pumpAndSettle();
  await tester.enterText(find.byKey(const Key('login-email')), email);
  await tester.enterText(find.byKey(const Key('login-password')), FakeBackend.password);
  await tester.ensureVisible(find.byKey(const Key('login-submit')));
  await tester.tap(find.byKey(const Key('login-submit')));
  await tester.pumpAndSettle();
}

void _go(WidgetTester tester, String location) =>
    GoRouter.of(tester.element(find.byType(Scaffold).first)).push(location);

void main() {
  testWidgets('home shows out-of-stock items and overview charts', (tester) async {
    await _signIn(tester);

    expect(find.text('Out of stock'), findsWidgets);
    expect(find.byType(ItemTile), findsWidgets);
    await tester.scrollUntilVisible(find.text('Overview'), 300, scrollable: find.byType(Scrollable).first);
    // Charts start folded to a row of figures; the chevron opens them.
    expect(find.text('Stock status'), findsOneWidget);
    expect(find.byType(ChartDigest), findsNWidgets(2));
    expect(find.byType(DonutChart), findsNothing);
    final stockCard = find.ancestor(of: find.text('Stock status'), matching: find.byType(CollapsibleCard));
    await tester.ensureVisible(stockCard);
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: stockCard, matching: find.byType(ExpandChevron)));
    await tester.pumpAndSettle();
    expect(find.byType(DonutChart), findsOneWidget);
    expect(find.byType(ChartDigest), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('home starts with the work waiting for the person, then the figures', (tester) async {
    await _signIn(tester);

    expect(find.text('Waiting for you'), findsOneWidget);
    expect(
      tester.getTopLeft(find.text('Waiting for you')).dy,
      lessThan(tester.getTopLeft(find.text('At a glance')).dy),
    );
    // A task is listed once: not repeated among the figures.
    expect(find.text('Waiting for my approval'), findsOneWidget);
    await tester.tap(find.byKey(const Key('todo-awaiting_me')));
    await tester.pumpAndSettle();
    expect(find.widgetWithText(AppBar, 'Approvals'), findsOneWidget);
  });

  testWidgets('purchase orders open filtered; stock counts offer the website', (tester) async {
    final opened = <Uri>[];
    await _signIn(tester, openLink: (uri) async {
      opened.add(uri);
      return true;
    });

    await tester.tap(find.byKey(const Key('todo-pos_to_approve')));
    await tester.pumpAndSettle();
    expect(find.widgetWithText(AppBar, 'Purchasing'), findsOneWidget);
    expect(tester.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'Awaiting approval')).selected, isTrue);
    expect(find.textContaining('PO-'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('todo-counts_to_approve')));
    await tester.pumpAndSettle();
    expect(opened, isEmpty);
    await tester.tap(find.text('Open website'));
    await tester.pumpAndSettle();
    expect(opened.single.toString(), 'https://store.kemmytech.com/counts?status=submitted');
    expect(tester.takeException(), isNull);
  });

  testWidgets('home says so when nothing is waiting', (tester) async {
    await _signIn(tester, email: 'engineer@kemmy.test');
    expect(find.text('You are all caught up'), findsOneWidget);
    expect(find.text('Waiting for you'), findsNothing);
  });

  testWidgets('large text on a narrow phone does not overflow', (tester) async {
    tester.platformDispatcher.textScaleFactorTestValue = 1.6;
    addTearDown(tester.platformDispatcher.clearAllTestValues);
    await _signIn(tester, size: const Size(1020, 2532));
    expect(tester.takeException(), isNull);
    for (final tab in ['Approvals', 'Requests', 'Stock', 'More']) {
      await tester.tap(find.widgetWithText(NavigationDestination, tab));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull, reason: tab);
    }
  });

  testWidgets('the main button does not cover the page numbers', (tester) async {
    await _signIn(tester);
    await tester.tap(find.widgetWithText(NavigationDestination, 'Requests'));
    await tester.pumpAndSettle();
    final button = tester.getRect(find.byType(FloatingActionButton));
    expect(button.overlaps(tester.getRect(find.byType(Pager))), isFalse);
  });

  testWidgets('reports screen renders every chart and switches period', (tester) async {
    await _signIn(tester);
    _go(tester, '/reports');
    await tester.pumpAndSettle();

    expect(find.text('Reports'), findsWidgets);
    expect(find.text('Stock status'), findsOneWidget);
    await tester.tap(find.text('12 months'));
    await tester.pumpAndSettle();
    expect(find.byType(ColumnChart), findsNothing);
    await tester.tap(find.text('Expand all'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.byType(ColumnChart), 300, scrollable: find.byType(Scrollable).last);
    expect(find.byType(ColumnChart), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('user edits their own name from the profile', (tester) async {
    await _signIn(tester);
    _go(tester, '/profile');
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Edit profile'));
    await tester.pumpAndSettle();

    final name = find.widgetWithText(TextFormField, 'Full name');
    await tester.enterText(name, 'Brian Okello Jr');
    // Changing the e-mail reveals the current-password field.
    expect(find.widgetWithText(TextFormField, 'Current password'), findsNothing);
    await tester.enterText(find.widgetWithText(TextFormField, 'E-mail'), 'brian.jr@example.com');
    await tester.pump();
    expect(find.widgetWithText(TextFormField, 'Current password'), findsOneWidget);
    await tester.enterText(find.widgetWithText(TextFormField, 'E-mail'), 'brian@kemmy.test');
    await tester.pump();

    await tester.ensureVisible(find.text('Save changes'));
    await tester.tap(find.text('Save changes'));
    await tester.pumpAndSettle();
    expect(find.text('Profile updated'), findsOneWidget);
    expect(find.text('Brian Okello Jr'), findsWidgets);
  });

  testWidgets('item detail shows stock level and store balances', (tester) async {
    await _signIn(tester);
    _go(tester, '/item/1');
    await tester.pumpAndSettle();

    expect(find.text('On hand, all stores'), findsOneWidget);
    expect(find.text('Balance per store'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
