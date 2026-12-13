import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:store_system/core/config/branding.dart';
import 'package:store_system/core/theme/app_theme.dart';

import '../helpers.dart';

void main() {
  test('parse / toHex / readable text colour', () {
    expect(BrandColors.parse('#7A1F2B'), const Color(0xFF7A1F2B));
    expect(BrandColors.parse('nope'), isNull);
    expect(BrandColors.toHex(const Color(0xFF7A1F2B)), '#7A1F2B');
    expect(BrandColors.onColor(const Color(0xFF12243E)), Colors.white);
    expect(BrandColors.onColor(const Color(0xFFFFE08A)), isNot(Colors.white));
  });

  test('buttons, FAB and app bar use the system primary colour', () {
    const brand = BrandColors(primary: Color(0xFF7A1F2B), accent: Color(0xFFD4A33A));
    final t = AppTheme.light(brand);
    final states = <WidgetState>{};
    expect(t.filledButtonTheme.style!.backgroundColor!.resolve(states), brand.primary);
    expect(t.elevatedButtonTheme.style!.backgroundColor!.resolve(states), brand.primary);
    expect(t.floatingActionButtonTheme.backgroundColor, brand.primary);
    expect(t.appBarTheme.backgroundColor, brand.primary);
    expect(t.colorScheme.primary, brand.primary);
  });

  test('text stays readable with any brand colour', () {
    for (final c in const [Color(0xFFF7D9E3), Color(0xFFFFFFFF), Color(0xFF8A8A8A), Color(0xFF12243E), Color(0xFF000000)]) {
      final t = AppTheme.light(BrandColors(primary: c, accent: c));
      double ratio(Color a, Color b) => BrandColors.contrast(a, b);
      expect(ratio(t.colorScheme.primary, Colors.white), greaterThanOrEqualTo(4.5), reason: '$c on cards');
      expect(ratio(t.colorScheme.primary, t.scaffoldBackgroundColor), greaterThanOrEqualTo(4.5), reason: '$c on page');
      expect(ratio(t.colorScheme.onPrimary, t.colorScheme.primary), greaterThanOrEqualTo(4.5), reason: '$c buttons');
      expect(ratio(t.appBarTheme.foregroundColor!, c), greaterThanOrEqualTo(4.5), reason: '$c app bar');
      expect(t.appBarTheme.backgroundColor, c);
      expect(ratio(t.tabBarTheme.labelColor!, c), greaterThanOrEqualTo(4.5), reason: '$c tabs on the app bar');
    }
  });

  test('badge text has AA contrast in light and dark', () {
    for (final b in Brightness.values) {
      for (final tone in Tone.values) {
        final c = ToneColors.of(tone, b);
        expect(BrandColors.contrast(c.foreground, c.background), greaterThanOrEqualTo(4.5), reason: '$tone $b');
      }
    }
  });

  test('colours come from /branding and are saved for the next start', () async {
    final cache = MemoryBrandingCache();
    final container = ProviderContainer(overrides: [
      ...fakeOverrides(),
      brandingCacheProvider.overrideWithValue(cache),
    ]);
    addTearDown(container.dispose);
    expect(container.read(brandColorsProvider), BrandColors.defaults);
    await container.read(appBrandingProvider.future);
    expect(container.read(brandColorsProvider).primary, const Color(0xFF12243E));
    expect((await cache.load())?.primary, const Color(0xFF12243E));
  });

  test('saved colours are used before the server answers', () {
    final container = ProviderContainer(overrides: [
      ...fakeOverrides(),
      cachedBrandingProvider.overrideWithValue(
        const AppBranding(name: 'X', primary: Color(0xFF7A1F2B), accent: Color(0xFFD4A33A)),
      ),
    ]);
    addTearDown(container.dispose);
    expect(container.read(brandColorsProvider).primary, const Color(0xFF7A1F2B));
  });
}
