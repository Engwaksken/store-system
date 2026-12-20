import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:store_system/app.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/features/stock/presentation/barcode_scanner.dart';

import '../helpers.dart';

Future<void> _openNewRequest(WidgetTester tester, String scanned) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(ProviderScope(
    retry: (_, _) => null,
    overrides: [
      ...fakeOverrides(backend: FakeBackend()),
      // No camera in tests: the "scan" returns a fixed code.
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
  GoRouter.of(tester.element(find.byType(Scaffold).first)).go('/request/new');
  await tester.pumpAndSettle();
  await tester.tap(find.text('Search items').first);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('scanning a label picks the item for the request line', (tester) async {
    await _openNewRequest(tester, 'CEM-425');
    await tester.tap(find.byKey(const Key('item-picker-scan')));
    await tester.pumpAndSettle();

    expect(find.text('Choose an item'), findsNothing); // picker closed
    expect(find.text('Cement 42.5R (CEM-425)'), findsOneWidget);
  });

  testWidgets('an unknown code says so and keeps the picker open', (tester) async {
    await _openNewRequest(tester, 'NO-SUCH-CODE');
    await tester.tap(find.byKey(const Key('item-picker-scan')));
    await tester.pumpAndSettle();

    expect(find.text('No item has the code NO-SUCH-CODE.'), findsOneWidget);
    expect(find.text('Choose an item'), findsOneWidget);
  });
}
