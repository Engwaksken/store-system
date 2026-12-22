import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:store_system/app.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/core/layout/responsive.dart';
import 'package:store_system/features/requests/presentation/request_card.dart';

import '../helpers.dart';

/// Opens every screen on small and large phones, in portrait and landscape, on tablets and with
/// large text, and fails on any layout overflow ("RenderFlex overflowed") or other build error.
class _Device {
  const _Device(this.name, this.width, this.height, {this.text = 1.0});
  final String name;
  final double width; // logical pixels
  final double height;
  final double text;
}

const _devices = [
  _Device('small phone', 320, 568),
  _Device('small phone, large text', 320, 568, text: 1.3),
  _Device('phone', 360, 800),
  _Device('phone, largest text', 412, 915, text: 2.0),
  _Device('phone landscape', 800, 360),
  _Device('small tablet', 600, 960),
  _Device('tablet portrait', 800, 1280),
  _Device('tablet landscape', 1280, 800),
  _Device('large tablet landscape', 1366, 1024, text: 1.3),
];

const _routes = [
  '/home',
  '/approvals',
  '/requests',
  '/stock',
  '/more',
  '/request/new',
  '/request/1',
  '/request/1/issue',
  '/store',
  '/issues',
  '/issues/1',
  '/receipts',
  '/receipts/new',
  '/receipts/1',
  '/adjustments/new',
  '/transfers',
  '/transfers/new',
  '/transfers/1',
  '/returns',
  '/purchasing',
  '/purchasing?tab=orders',
  '/purchasing/pr/1',
  '/purchasing/po/1',
  '/item/1',
  '/claims',
  '/claims/new',
  '/claims/1',
  '/users',
  '/users/new',
  '/users/1',
  '/feedback',
  '/feedback/new',
  '/feedback/1',
  '/notifications',
  '/profile',
  '/profile/edit',
  '/reports',
  '/site-reports',
  '/site-reports/new',
  '/site-reports/1',
  '/site-reports/1/edit',
];

/// Lets loading finish without waiting on animations that never stop (progress spinners).
Future<void> _settle(WidgetTester tester) async {
  for (var i = 0; i < 20; i++) {
    await tester.pump(const Duration(milliseconds: 100));
    if (!tester.binding.hasScheduledFrame) return;
  }
}

void main() {
  for (final d in _devices) {
    testWidgets('every screen lays out: ${d.name} (${d.width.toInt()}x${d.height.toInt()}, text ${d.text}x)', (
      tester,
    ) async {
      tester.view.physicalSize = Size(d.width * 3, d.height * 3);
      tester.view.devicePixelRatio = 3;
      tester.platformDispatcher.textScaleFactorTestValue = d.text;
      addTearDown(tester.view.reset);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      final problems = <String>[];
      final previous = FlutterError.onError;
      String where = '/login';
      FlutterError.onError = (details) {
        final first = details.exceptionAsString().split('\n').first;
        final text = details.toString();
        final m = RegExp(r'error-causing widget was:\s*\n\s*(.+?)\n\s*(\S+\.dart:\d+)').firstMatch(text);
        final loc = m == null ? '' : '${m.group(1)} ${m.group(2)!.split('/').last}';
        problems.add('$where: $first $loc'.trim());
      };
      addTearDown(() => FlutterError.onError = previous);

      await tester.pumpWidget(
        ProviderScope(
          retry: (_, _) => null,
          overrides: fakeOverrides(backend: FakeBackend()),
          child: const StoreSystemApp(),
        ),
      );
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const Key('login-email')), 'brian@kemmy.test');
      await tester.enterText(find.byKey(const Key('login-password')), FakeBackend.password);
      await tester.ensureVisible(find.byKey(const Key('login-submit')));
      await tester.tap(find.byKey(const Key('login-submit')));
      await tester.pumpAndSettle();

      for (final r in _routes) {
        where = r;
        final router = GoRouter.of(tester.element(find.byType(Scaffold).first));
        router.go(r);
        await _settle(tester);
        // Scroll to the bottom of the main list, so content further down is laid out too.
        final scrollables = find.byType(Scrollable);
        if (scrollables.evaluate().isNotEmpty) {
          for (var i = 0; i < 6; i++) {
            await tester.drag(scrollables.last, const Offset(0, -600), warnIfMissed: false);
            await tester.pump();
          }
          await _settle(tester);
        }
      }

      FlutterError.onError = previous;
      final found = problems.toSet().toList();
      for (final p in found) {
        debugPrint('LAYOUT ${d.name}: $p');
      }
      expect(found, isEmpty);
    });
  }

  test('card columns for common screen widths (list width after the rail and padding)', () {
    expect(gridColumns(320 - 32, gap: 12), 1); // small phone
    expect(gridColumns(412 - 32, gap: 12), 1); // large phone
    expect(gridColumns(600 - 81 - 32, gap: 12), 1); // small tablet, foldable
    expect(gridColumns(800 - 81 - 32, gap: 12), 2); // 10" tablet portrait, phone on its side
    expect(gridColumns(1280 - 81 - 48, gap: 12), 3); // tablet landscape
  });

  for (final (name, size, rail) in [
    ('phone', const Size(360, 800), false),
    ('phone on its side', const Size(800, 360), true),
    ('tablet portrait', const Size(800, 1280), true),
    ('tablet landscape', const Size(1280, 800), true),
  ]) {
    testWidgets('navigation and list columns adapt: $name', (tester) async {
      tester.view.physicalSize = size * 3;
      tester.view.devicePixelRatio = 3;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(
        ProviderScope(
          retry: (_, _) => null,
          overrides: fakeOverrides(backend: FakeBackend()),
          child: const StoreSystemApp(),
        ),
      );
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const Key('login-email')), 'brian@kemmy.test');
      await tester.enterText(find.byKey(const Key('login-password')), FakeBackend.password);
      await tester.ensureVisible(find.byKey(const Key('login-submit')));
      await tester.tap(find.byKey(const Key('login-submit')));
      await tester.pumpAndSettle();

      expect(find.byType(NavigationRail), rail ? findsOneWidget : findsNothing);
      expect(find.byType(NavigationBar), rail ? findsNothing : findsOneWidget);

      GoRouter.of(tester.element(find.byType(Scaffold).first)).go('/requests');
      await _settle(tester);
      // The test font is wider than real fonts (it widens the rail), so work from the list's width.
      final listWidth = tester.getSize(find.byType(ListView).last).width - 32;
      final columns = gridColumns(listWidth, gap: 12);
      if (name == 'tablet landscape') expect(columns, 3);
      final cards = find.byType(RequestCard).evaluate().toList();
      expect(cards.length, greaterThanOrEqualTo(columns));
      // The first row holds [columns] cards at the same height.
      final top = tester.getTopLeft(find.byWidget(cards.first.widget)).dy;
      final inFirstRow = cards.where((e) => tester.getTopLeft(find.byWidget(e.widget)).dy == top).length;
      expect(inFirstRow, columns);
    });
  }
}
