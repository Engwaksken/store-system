import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:store_system/core/api/token_storage.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/core/theme/app_theme.dart';
import 'package:store_system/features/auth/data/auth_controller.dart';
import 'package:store_system/features/operations/data/ops_repository.dart';
import 'package:store_system/features/operations/domain/ops_models.dart';
import 'package:store_system/features/operations/presentation/photo_proof.dart';
import 'package:store_system/features/requests/domain/request_models.dart';
import 'package:store_system/features/operations/presentation/stock_ops_screens.dart';

import '../helpers.dart';

const _photo = PickedPhoto(path: 'dn.jpg', name: 'dn.jpg', bytes: [1, 2, 3]);

Future<ProviderContainer> _signedIn(WidgetTester tester, FakeBackend backend) async {
  final token = fakeLogin(backend, email: 'brian@kemmy.test');
  final container = ProviderContainer(
    retry: (_, _) => null,
    overrides: [
      ...fakeOverrides(backend: backend, tokens: MemoryTokenStorage(token)),
      photoPickerProvider.overrideWithValue((_, {required camera}) async => _photo),
    ],
  );
  await tester.runAsync(() => container.read(authControllerProvider.notifier).restore());
  return container;
}

Future<ReceiptDetail> _receipt(ProviderContainer c, {PickedPhoto? photo}) => c.read(opsRepositoryProvider).createReceipt(
      storeId: 1,
      receivedOn: '2026-12-20',
      supplierName: 'Hima Cement',
      lines: [DraftLine(item: const ItemRef(id: 1, sku: 'CEM-425', name: 'Cement', unit: 'bag'), qty: '10', unitCost: '30000')],
      idempotencyKey: newIdempotencyKey(),
      deliveryNote: photo,
    );

void main() {
  testWidgets('a receipt sent with its delivery note photo shows it', (tester) async {
    final backend = FakeBackend();
    final c = await _signedIn(tester, backend);
    final r = (await tester.runAsync(() => _receipt(c, photo: _photo)))!;
    expect(r.proof.photos.single.kindLabel, 'Delivery note');
    expect(r.lines, hasLength(1));
  });

  testWidgets('add a photo to a recorded receipt from its screen', (tester) async {
    final backend = FakeBackend();
    final c = await _signedIn(tester, backend);
    final r = (await tester.runAsync(() => _receipt(c)))!;
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(UncontrolledProviderScope(
      container: c,
      child: MaterialApp(theme: AppTheme.light(), home: ReceiptDetailScreen(id: r.summary.id)),
    ));
    await tester.pumpAndSettle();
    expect(find.text('No photos yet.'), findsOneWidget);

    await tester.ensureVisible(find.byKey(const Key('photo-add')));
    await tester.tap(find.byKey(const Key('photo-add')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('photo-kind-goods')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('photo-source-camera')));
    await tester.pumpAndSettle();

    expect(find.text('Photo added.'), findsOneWidget);
    expect(find.textContaining('Goods on arrival'), findsOneWidget);
    expect(find.text('No photos yet.'), findsNothing);
  });
}
