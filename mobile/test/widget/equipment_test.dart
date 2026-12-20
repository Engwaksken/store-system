import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:store_system/app.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/features/stock/presentation/barcode_scanner.dart';

import '../helpers.dart';

Future<void> _signIn(WidgetTester tester, {String scanned = 'EQ-0001'}) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(ProviderScope(
    retry: (_, _) => null,
    overrides: [
      ...fakeOverrides(backend: FakeBackend()),
      barcodeScannerProvider.overrideWithValue((_) async => scanned),
    ],
    child: const StoreSystemApp(),
  ));
  await tester.pumpAndSettle();
  await tester.enterText(find.byKey(const Key('login-email')), 'brian@kemmy.test');
  await tester.enterText(find.byKey(const Key('login-password')), FakeBackend.password);
  await tester.ensureVisible(find.byKey(const Key('login-submit')));
  await tester.tap(find.byKey(const Key('login-submit')));
  await tester.pumpAndSettle();
  GoRouter.of(tester.element(find.byType(Scaffold).first)).go('/equipment');
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('list shows overdue equipment', (tester) async {
    await _signIn(tester);
    expect(find.text('Concrete mixer 350L'), findsOneWidget);
    expect(find.text('Poker vibrator'), findsOneWidget);
    expect(find.text('Overdue'), findsWidgets);
  });

  testWidgets('scan a label, check it out, then record its return', (tester) async {
    await _signIn(tester);
    await tester.tap(find.byKey(const Key('equipment-scan')));
    await tester.pumpAndSettle();
    expect(find.text('EQ-0001'), findsOneWidget); // detail app bar

    await tester.tap(find.byKey(const Key('eq-check-out')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('eq-project')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('PRJ-001 · Kira Road Apartments').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('eq-holder-name')), 'Foreman Joe');
    await tester.tap(find.byKey(const Key('eq-check-out-submit')));
    await tester.pumpAndSettle();
    expect(find.text('Checked out.'), findsOneWidget);
    expect(find.text('Foreman Joe'), findsWidgets);

    await tester.tap(find.byKey(const Key('eq-check-in')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('eq-condition-save')));
    await tester.pumpAndSettle();
    expect(find.text('Returned.'), findsWidgets);
    expect(find.byKey(const Key('eq-check-out')), findsOneWidget);
  });
}
