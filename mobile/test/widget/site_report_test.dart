import 'dart:convert';

import 'package:decimal/decimal.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:store_system/app.dart';
import 'package:store_system/core/api/token_storage.dart';
import 'package:store_system/core/fake/fake_backend.dart';
import 'package:store_system/core/offline/outbox.dart';
import 'package:store_system/features/operations/presentation/photo_proof.dart';
import 'package:store_system/features/site_reports/domain/site_report_models.dart';

import '../helpers.dart';

const _photo = PickedPhoto(path: 'b.jpg', name: 'b.jpg', bytes: [1, 2, 3]);

/// The whole app, signed in as [email], on [route].
Future<ProviderContainer> _open(WidgetTester tester, FakeBackend backend, String email, String route) async {
  tester.view.physicalSize = const Size(1200, 6000); // tall: every field is on screen
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  final container = ProviderContainer(
    retry: (_, _) => null,
    overrides: [
      ...fakeOverrides(backend: backend, tokens: MemoryTokenStorage(fakeLogin(backend, email: email))),
      photoPickerProvider.overrideWithValue((_, {required camera}) async => _photo),
    ],
  );
  addTearDown(container.dispose);
  await tester.pumpWidget(UncontrolledProviderScope(container: container, child: const StoreSystemApp()));
  await tester.pumpAndSettle();
  GoRouter.of(tester.element(find.byType(Scaffold).first)).push(route);
  await tester.pumpAndSettle();
  return container;
}

Future<void> _tap(WidgetTester tester, Finder f) async {
  await tester.ensureVisible(f);
  await tester.pumpAndSettle();
  await tester.tap(f);
  await tester.pumpAndSettle();
}

Future<void> _pickSite(WidgetTester tester) async {
  await _tap(tester, find.byType(DropdownButtonFormField<dynamic>).evaluate().isEmpty ? find.text('Site') : find.byType(DropdownButtonFormField<dynamic>));
  await _tap(tester, find.textContaining('PRJ-001').last);
}

Future<void> _addPhoto(WidgetTester tester, String kind) async {
  await _tap(tester, find.byKey(const Key('site-report-add-photo')));
  await _tap(tester, find.byKey(Key('photo-kind-$kind')));
  await _tap(tester, find.byKey(const Key('photo-source-camera')));
}

Map<String, dynamic> _get(FakeBackend b, String path) => ((b.handle(
  method: 'GET', path: path, authorization: 'Bearer ${fakeLogin(b)}').body as Map)['data'] as Map).cast<String, dynamic>();

void main() {
  test('a note is needed when more is used than was on site or the count differs', () {
    final forty = Decimal.parse('40.000');
    expect(siteLineNeedsNote(forty, '12.5', ''), isNull);
    expect(siteLineNeedsNote(forty, '12.5', '27.5'), isNull);
    expect(siteLineNeedsNote(forty, '12.5', '27'), contains('27.5'));
    expect(siteLineNeedsNote(forty, '41', ''), contains('More than was on site'));
    expect(siteLineNeedsNote(forty, '', ''), isNull);
  });

  test('what is left is calculated from what was used', () {
    final forty = Decimal.parse('40.000');
    expect([for (final used in ['12.5', '40', '0', '', '.', '41']) siteLineLeft(forty, used)], ['27.5', '0', '40', '', '', '']);
  });

  test('entries saved by the previous app version still open, and photos survive a restart', () {
    final old = {'key': 'a', 'user_id': 5, 'kind': 'receipt', 'title': 'R', 'path': '/receipts', 'body': <String, dynamic>{}, 'saved_at': '2026-12-20T08:00:00.000Z', 'photo_path': 'x.jpg', 'photo_name': 'x.jpg'};
    expect(OutboxEntry.fromJson(old).photoCount, 1);
    final entry = OutboxEntry.fromJson({
      ...old,
      'photo_path': null,
      'photos': [
        {'field': 'photos_balance', 'path': 'a.jpg', 'name': 'a.jpg'},
        {'field': 'photos_used', 'path': 'b.jpg', 'name': 'b.jpg'},
      ],
    });
    final again = OutboxEntry.fromJson(jsonDecode(jsonEncode(entry.toJson())) as Map<String, dynamic>);
    expect(again.photos.map((p) => p.field), ['photos_balance', 'photos_used']);
  });

  testWidgets('the site team submits a daily report with materials and a balance photo', (tester) async {
    final backend = FakeBackend();
    await _open(tester, backend, 'engineer@kemmy.test', '/site-reports/new');
    await _pickSite(tester);
    expect(find.textContaining('On site: 40'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('site-report-used-1')), '15');
    await tester.enterText(find.byKey(const Key('site-report-counted-1')), '24');
    await tester.enterText(find.byKey(const Key('site-report-work_done')), 'Cast the slab');
    await tester.pumpAndSettle();
    await _tap(tester, find.byKey(const Key('site-report-submit')));
    expect(find.text('Please fix the highlighted fields.'), findsOneWidget); // the count is one short: explain
    await tester.enterText(find.byKey(const Key('site-report-note-1')), 'One bag got wet');
    await _tap(tester, find.byKey(const Key('site-report-submit')));
    expect(find.textContaining('Add at least one photo'), findsOneWidget);
    await _addPhoto(tester, 'balance');
    await _addPhoto(tester, 'progress');
    expect(find.byType(PickedPhotoThumb), findsNWidgets(2));
    await _tap(tester, find.byTooltip('Remove photo').last);
    expect(find.byType(PickedPhotoThumb), findsOneWidget);
    await _tap(tester, find.byKey(const Key('site-report-submit')));

    final r = _get(backend, 'site-reports/2');
    expect(r['status'], 'submitted');
    expect((r['photos'] as List).single['kind'], 'balance');
    final cement = (r['materials'] as List).first as Map;
    expect([cement['used'], cement['balance'], cement['difference'], cement['note']], ['15.000', '24.000', '-1.000', 'One bag got wet']);
    expect(find.textContaining('Used 15'), findsOneWidget); // now on the report itself
  });

  testWidgets('counted left fills in from used, and is only sent as a count when changed', (tester) async {
    final backend = FakeBackend();
    await _open(tester, backend, 'engineer@kemmy.test', '/site-reports/new');
    await _pickSite(tester);
    final used = find.byKey(const Key('site-report-used-1'));
    final counted = find.byKey(const Key('site-report-counted-1'));
    String left() => tester.widget<TextFormField>(counted).controller!.text;
    Future<void> type(Finder field, String text) async {
      await tester.enterText(field, text);
      await tester.pumpAndSettle();
    }

    await type(used, '15');
    expect(left(), '25');
    expect(find.textContaining('Calculated'), findsOneWidget);
    await type(counted, '24');
    expect(find.textContaining('Calculated'), findsNothing);
    await type(used, '16');
    expect(left(), '24'); // a real count is kept
    await type(counted, '');
    await type(used, '12.5');
    expect(left(), '27.5');
    await type(used, '');
    expect(left(), '');
    await type(used, '10');
    await _tap(tester, find.byKey(const Key('site-report-draft')));

    final cement = (_get(backend, 'site-reports/2')['materials'] as List).first as Map;
    expect([cement['used'], cement['counted'], cement['balance']], ['10.000', null, '30.000']);
    await _open(tester, backend, 'engineer@kemmy.test', '/site-reports/2/edit');
    expect(left(), '30'); // calculated again when the draft is opened
  });

  testWidgets('with no signal the report waits on the phone and is sent once', (tester) async {
    final backend = FakeBackend();
    final c = await _open(tester, backend, 'engineer@kemmy.test', '/site-reports/new');
    await _pickSite(tester);
    await tester.enterText(find.byKey(const Key('site-report-work_done')), 'Walls');
    backend.offline = true;
    await _tap(tester, find.byKey(const Key('site-report-submit')));
    final entry = c.read(outboxProvider).entries.single;
    expect(entry.kind, 'site_report');
    expect(entry.body['offline'], 1);

    backend.offline = false;
    await tester.runAsync(() => c.read(outboxProvider.notifier).flush());
    await tester.pumpAndSettle();
    expect(c.read(outboxProvider).isEmpty, isTrue);
    expect(_get(backend, 'site-reports/2')['status'], 'submitted');
  });

  testWidgets('a weekly report starts with the text of the daily ones', (tester) async {
    await _open(tester, FakeBackend(), 'engineer@kemmy.test', '/site-reports/new');
    await _pickSite(tester);
    await _tap(tester, find.byKey(const Key('site-report-type-weekly')));
    expect(find.textContaining('added up from 1 daily report'), findsOneWidget);
    expect(find.text('Daily: Formwork for the first-floor slab.'), findsOneWidget);
    expect(find.byKey(const Key('site-report-used-1')), findsNothing);
  });

  testWidgets('the project manager returns a report, and the site team corrects it', (tester) async {
    final backend = FakeBackend();
    await _open(tester, backend, 'brian@kemmy.test', '/site-reports/1');
    expect(find.bySemanticsLabel('Step 2 of 4: Submitted, now'), findsOneWidget);
    await _tap(tester, find.bySemanticsLabel(RegExp('^Open photo')).first);
    expect(find.text('1 of 1'), findsOneWidget); // the full-screen viewer
    await _tap(tester, find.byType(CloseButton));
    await _tap(tester, find.byKey(const Key('site-report-return')));
    await tester.enterText(find.byType(TextField).last, 'How many bags are left?');
    await tester.pumpAndSettle();
    await _tap(tester, find.widgetWithText(FilledButton, 'Return'));
    expect(_get(backend, 'site-reports/1')['status'], 'returned');

    await _open(tester, backend, 'engineer@kemmy.test', '/site-reports/1/edit');
    expect(find.textContaining('How many bags are left?'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('site-report-counted-1')), ''); // counted: typed over the calculated 28
    await tester.enterText(find.byKey(const Key('site-report-counted-1')), '28');
    await _addPhoto(tester, 'used');
    await _tap(tester, find.byKey(const Key('site-report-submit')));
    final r = _get(backend, 'site-reports/1');
    expect(r['status'], 'submitted');
    expect((r['photos'] as List), hasLength(2));
    expect(((r['materials'] as List).first as Map)['counted'], '28.000');
  });

  testWidgets('the project manager sends a report on with a summary', (tester) async {
    final backend = FakeBackend();
    await _open(tester, backend, 'brian@kemmy.test', '/site-reports/1');
    await _tap(tester, find.byKey(const Key('site-report-send')));
    await tester.enterText(find.byKey(const Key('site-report-summary')), 'On plan.');
    await _tap(tester, find.widgetWithText(FilledButton, 'Send'));
    expect(_get(backend, 'site-reports/1')['status'], 'sent');
    expect(find.text('On plan.'), findsOneWidget);
    expect(find.byKey(const Key('site-report-send')), findsNothing);
  });
}
