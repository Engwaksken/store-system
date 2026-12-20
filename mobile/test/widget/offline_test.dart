import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:store_system/core/api/providers.dart';
import 'package:store_system/core/api/token_storage.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/core/offline/offline_store.dart';
import 'package:store_system/core/offline/outbox.dart';
import 'package:store_system/core/offline/response_cache.dart';
import 'package:store_system/core/theme/app_theme.dart';
import 'package:store_system/features/auth/data/auth_controller.dart';
import 'package:store_system/features/offline/outbox_screen.dart';
import 'package:store_system/features/operations/presentation/issue_screens.dart';

import '../helpers.dart';

Future<(ProviderContainer, FakeBackend, String)> _signedIn(WidgetTester tester, {FakeBackend? backend, OfflineStore? store}) async {
  final b = backend ?? FakeBackend();
  final token = fakeLogin(b);
  final container = ProviderContainer(
    retry: (_, _) => null,
    overrides: fakeOverrides(backend: b, tokens: MemoryTokenStorage(token), store: store),
  );
  await tester.runAsync(() => container.read(authControllerProvider.notifier).restore());
  expect(container.read(authControllerProvider), isA<AuthSignedIn>());
  return (container, b, 'Bearer $token');
}

Map<String, dynamic> _call(FakeBackend b, String auth, String method, String path, {Map<String, dynamic>? body}) {
  final res = b.handle(method: method, path: path, body: body, authorization: auth);
  expect(res.status, lessThan(300), reason: '$method $path -> ${res.status} ${res.body}');
  return (res.body as Map).cast<String, dynamic>();
}

void main() {
  testWidgets('an issue made without signal is saved, then sent once when the signal is back', (tester) async {
    final (container, backend, auth) = await _signedIn(tester);
    addTearDown(container.dispose);
    final reqId = ((_call(backend, auth, 'GET', 'issues/queue')['data'] as List).first as Map)['id'] as int;
    final form = _call(backend, auth, 'GET', 'requests/$reqId/issue')['data'] as Map;
    for (final l in (form['lines'] as List).cast<Map>()) {
      _call(
        backend,
        auth,
        'POST',
        'adjustments',
        body: {'store_id': 1, 'item_id': (l['item'] as Map)['id'], 'qty_delta': '1000', 'reason': 'Test stock top-up'},
      );
    }

    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      UncontrolledProviderScope(
        container: container,
        child: MaterialApp(
          theme: AppTheme.light(),
          home: Builder(
            builder: (context) => Scaffold(
              body: Column(
                children: [
                  const OfflineBanner(),
                  FilledButton(
                    onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => IssueFormScreen(requestId: reqId))),
                    child: const Text('open'),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();

    backend.offline = true; // the signal drops after the form loaded
    await tester.tap(find.text('Issue & create voucher'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Issue'));
    await tester.pumpAndSettle();

    expect(find.textContaining('saved on this phone'), findsOneWidget);
    expect(find.byType(IssueFormScreen), findsNothing); // back where they came from
    expect(find.textContaining('1 waiting to send'), findsOneWidget);
    expect(find.textContaining('No connection'), findsOneWidget);
    final entry = container.read(outboxProvider).entries.single;
    expect(entry.kind, 'issue');
    expect(entry.body['notes'], contains('Recorded on the phone without signal'));

    // Still no signal: it stays, counted as an attempt.
    await tester.runAsync(() => container.read(outboxProvider.notifier).flush());
    expect(container.read(outboxProvider).entries.single.attempts, 1);

    backend.offline = false;
    await tester.runAsync(() => container.read(outboxProvider.notifier).flush());
    await tester.pumpAndSettle();
    expect(container.read(outboxProvider).isEmpty, isTrue);
    expect(find.textContaining('waiting to send'), findsNothing);
    final vouchers = _call(backend, auth, 'GET', 'issues')['data'] as List;
    expect(vouchers, hasLength(1));

    // Sending the same document again (e.g. the first reply was lost) does not issue twice.
    final again = backend.handle(method: 'POST', path: 'requests/$reqId/issue', body: entry.body, authorization: auth);
    expect(again.status, lessThan(300));
    expect(_call(backend, auth, 'GET', 'issues')['data'] as List, hasLength(1));
  });

  testWidgets('screens opened before still show with no signal, and saved screens go at sign-out', (tester) async {
    final (container, backend, _) = await _signedIn(tester);
    addTearDown(container.dispose);
    final api = container.read(apiClientProvider);
    final online = await tester.runAsync(() => api.get('/issues/queue'));
    expect(container.read(offlineProvider), isFalse);

    backend.offline = true;
    final saved = await tester.runAsync(() => api.get('/issues/queue'));
    expect(saved!['_offline'], isTrue);
    expect(saved['data'], online!['data']);
    expect(container.read(offlineProvider), isTrue);
    // Never opened: no saved copy, the usual error.
    final error = await tester.runAsync(() async {
      try {
        await api.get('/receipts');
        return null;
      } catch (e) {
        return e;
      }
    });
    expect(isUnreachable(error!), isTrue);

    backend.offline = false;
    await tester.runAsync(() => container.read(authControllerProvider.notifier).logout());
    expect(await tester.runAsync(() => container.read(responseCacheProvider).get('issues/queue')), isNull);
  });

  testWidgets('a document the server refuses waits for the user; others are still sent; outbox survives a restart', (tester) async {
    final store = MemoryOfflineStore();
    final backend = FakeBackend();
    final (container, _, auth) = await _signedIn(tester, backend: backend, store: store);
    final outbox = container.read(outboxProvider.notifier);
    await tester.runAsync(() async {
      await outbox.add(
        kind: 'issue',
        title: 'Issue on MR-404',
        path: '/requests/99999/issue',
        body: {
          'store_id': 1,
          'qty': {'1': '1'},
          'recipient_name': 'Musa',
          'idempotency_key': 'k-bad',
        },
      );
      await outbox.add(
        kind: 'receipt',
        title: 'Receipt from Hima',
        path: '/receipts',
        noteField: 'notes',
        body: {
          'store_id': 1,
          'received_on': '2026-12-20',
          'supplier_name': 'Hima',
          'idempotency_key': 'k-good',
          'lines': [
            {'item_id': 2, 'qty': '5', 'unit_cost': '30000'},
          ],
        },
      );
    });
    container.dispose();

    // The phone restarts: the outbox is read back from storage.
    final (again, _, _) = await _signedIn(tester, backend: backend, store: store);
    addTearDown(again.dispose);
    await tester.runAsync(() => again.read(outboxProvider.notifier).flush());
    final left = again.read(outboxProvider).entries;
    expect(left, hasLength(1));
    expect(left.single.key, 'k-bad');
    expect(left.single.needsAttention, isTrue);
    expect(again.read(outboxProvider).waiting, 0);
    final receipts = _call(backend, auth, 'GET', 'receipts')['data'] as List;
    expect(receipts.where((r) => (r as Map)['supplier_name'] == 'Hima'), isNotEmpty);

    await tester.pumpWidget(
      UncontrolledProviderScope(
        container: again,
        child: MaterialApp(theme: AppTheme.light(), home: const OutboxScreen()),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Issue on MR-404'), findsOneWidget);
    expect(find.textContaining('Refused:'), findsOneWidget);
    await tester.tap(find.byType(PopupMenuButton<String>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Discard'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Discard'));
    await tester.runAsync(() => Future<void>.delayed(Duration.zero));
    await tester.pumpAndSettle();
    expect(find.text('Nothing waiting'), findsOneWidget);
  });
}
