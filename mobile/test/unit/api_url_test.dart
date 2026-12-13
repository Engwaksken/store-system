import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:store_system/core/config/api_url.dart';
import 'package:store_system/core/config/app_config.dart';
import 'package:store_system/core/config/branding.dart';
import 'package:store_system/core/fake/fake_backend.dart';

import '../helpers.dart';

void main() {
  const current = 'https://store.kemmytech.com/api/v1';
  const next = 'https://new.example.com/api/v1';

  test('normalizeApiUrl keeps only http(s) addresses, without trailing slashes', () {
    expect(normalizeApiUrl(' https://new.example.com/api/v1// '), next);
    expect(normalizeApiUrl('http://10.0.2.2:8000/api/v1'), 'http://10.0.2.2:8000/api/v1');
    expect(normalizeApiUrl(''), isNull);
    expect(normalizeApiUrl(null), isNull);
    expect(normalizeApiUrl('not a url'), isNull);
    expect(normalizeApiUrl('ftp://files.example.com/api'), isNull);
  });

  test('a new address is saved only when it answers', () async {
    final store = MemoryApiUrlStore();
    final checked = <String>[];
    Future<bool> check(String url) async {
      checked.add(url);
      return url == next;
    }

    Future<bool> adopt(String? announced) =>
        adoptAnnouncedApiUrl(announced: announced, currentUrl: current, store: store, check: check);

    expect(await adopt(null), isFalse);
    expect(await adopt('$current/'), isFalse, reason: 'same address');
    expect(await adopt('https://typo.example.com/api/v1'), isFalse, reason: 'does not answer');
    expect(await store.load(), isNull);

    expect(await adopt(next), isTrue);
    expect(await store.load(), next);
    expect(await adopt(next), isFalse, reason: 'already saved, not checked again');
    expect(checked, ['https://typo.example.com/api/v1', next]);

    // Changed back in Settings before the app restarted.
    expect(await adopt(current), isFalse);
    expect(await store.load(), current);
  });

  test('the saved address replaces the built-in one', () {
    const built = AppConfig(apiBaseUrl: current, useFakeApi: false);
    final moved = built.withApiBaseUrl(next);
    expect(moved.normalizedBaseUrl, next);
    expect(moved.useFakeApi, isFalse);
    expect(moved.webPage('/counts').toString(), 'https://new.example.com/counts');
  });

  test('/branding announces the address and the app saves it for the next start', () async {
    final backend = FakeBackend()..announcedApiUrl = '$next/';
    final store = MemoryApiUrlStore();
    final container = ProviderContainer(overrides: [
      ...fakeOverrides(backend: backend),
      apiUrlStoreProvider.overrideWithValue(store),
      apiUrlCheckProvider.overrideWithValue((url) async => true),
    ]);
    addTearDown(container.dispose);

    final branding = await container.read(appBrandingProvider.future);
    expect(branding.apiBaseUrl, next);
    await pumpEventQueue();
    expect(await store.load(), next);
  });
}
