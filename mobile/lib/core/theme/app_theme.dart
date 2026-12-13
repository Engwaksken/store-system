import 'dart:math' as math;

import 'package:flutter/material.dart';

/// Brand colours.
class Brand {
  static const navy = Color(0xFF12243E);
  static const teal = Color(0xFF0F766E);
  static const gold = Color(0xFFC99A2E);
}

/// Badge colours for `status_tone` and dashboard `tone`.
enum Tone { pending, approved, rejected, partial, muted, navy, gold }

Tone toneFromStatus(String? statusTone) => switch (statusTone) {
      'pending' => Tone.pending,
      'approved' => Tone.approved,
      'rejected' => Tone.rejected,
      'partial' => Tone.partial,
      _ => Tone.muted,
    };

/// Dashboard card tone: `navy | gold | bad | ok | ""`.
Tone toneFromCard(String? tone) => switch (tone) {
      'navy' => Tone.navy,
      'gold' => Tone.gold,
      'bad' => Tone.rejected,
      'ok' => Tone.approved,
      _ => Tone.muted,
    };

/// Notification `kind`: `info | warn | bad | ok`.
Tone toneFromKind(String? kind) => switch (kind) {
      'warn' => Tone.pending,
      'bad' => Tone.rejected,
      'ok' => Tone.approved,
      _ => Tone.navy,
    };

/// Background + foreground pair with WCAG AA contrast in each brightness (light: the web badge colours).
class ToneColors {
  const ToneColors(this.background, this.foreground);
  final Color background;
  final Color foreground;

  static ToneColors of(Tone tone, Brightness brightness) {
    final dark = brightness == Brightness.dark;
    switch (tone) {
      case Tone.pending:
        return dark
            ? const ToneColors(Color(0xFF4A3A0A), Color(0xFFFCD34D))
            : const ToneColors(Color(0xFFFDF4E1), Color(0xFF875C00));
      case Tone.approved:
        return dark
            ? const ToneColors(Color(0xFF0E3B24), Color(0xFF86EFAC))
            : const ToneColors(Color(0xFFE6F4F2), Color(0xFF0F766E));
      case Tone.rejected:
        return dark
            ? const ToneColors(Color(0xFF4C1515), Color(0xFFFCA5A5))
            : const ToneColors(Color(0xFFFDECEA), Color(0xFFB42318));
      case Tone.partial:
        return dark
            ? const ToneColors(Color(0xFF172E54), Color(0xFF93C5FD))
            : const ToneColors(Color(0xFFE8EEFD), Color(0xFF1D4ED8));
      case Tone.muted:
        return dark
            ? const ToneColors(Color(0xFF2E3440), Color(0xFFCBD5E1))
            : const ToneColors(Color(0xFFEDF1F6), Color(0xFF56616F));
      case Tone.navy:
        return dark
            ? const ToneColors(Color(0xFF1E3A5F), Color(0xFFBFD7F5))
            : const ToneColors(Color(0xFFE7ECF3), Brand.navy);
      case Tone.gold:
        return dark
            ? const ToneColors(Color(0xFF4A3812), Color(0xFFF3D27A))
            : const ToneColors(Color(0xFFFBF2DF), Color(0xFF7A5300));
    }
  }
}

/// The system colours from the web app's Settings > Appearance (`/branding` -> `theme`).
class BrandColors {
  const BrandColors({this.primary = Brand.navy, this.accent = Brand.gold});

  /// Sidebar / headings on the web; app bar and buttons in the app.
  final Color primary;
  final Color accent;

  static const defaults = BrandColors();

  static const _ink = Color(0xFF111827);

  /// Text colour that stays readable on [background].
  static Color onColor(Color background) =>
      contrast(Colors.white, background) >= contrast(_ink, background) ? Colors.white : _ink;

  /// WCAG contrast ratio, 1 to 21.
  static double contrast(Color a, Color b) {
    final la = a.computeLuminance(), lb = b.computeLuminance();
    return (math.max(la, lb) + 0.05) / (math.min(la, lb) + 0.05);
  }

  /// [color], or the nearest darker (on a light [background]) or lighter shade of it with 4.5:1 contrast.
  /// Same rule as `App\Support\Theme::legible()` on the web: a pale brand colour must not make text unreadable.
  static Color legible(Color color, Color background) {
    final towards = onColor(background) == Colors.white ? Colors.white : Colors.black;
    for (var step = 0; step <= 20; step++) {
      final shade = Color.lerp(color, towards, step / 20)!;
      if (contrast(shade, background) >= 4.5) return shade;
    }
    return towards;
  }

  /// `#RRGGBB` -> Color, or null.
  static Color? parse(Object? hex) {
    if (hex is! String) return null;
    final m = RegExp(r'^#?([0-9a-fA-F]{6})$').firstMatch(hex.trim());
    return m == null ? null : Color(0xFF000000 | int.parse(m.group(1)!, radix: 16));
  }

  static String toHex(Color c) =>
      '#${(c.toARGB32() & 0xFFFFFF).toRadixString(16).padLeft(6, '0').toUpperCase()}';

  @override
  bool operator ==(Object other) => other is BrandColors && other.primary == primary && other.accent == accent;

  @override
  int get hashCode => Object.hash(primary, accent);
}

class AppTheme {
  static ThemeData light([BrandColors brand = BrandColors.defaults]) {
    final page = Color.alphaBlend(brand.primary.withValues(alpha: 0.03), const Color(0xFFF1F4F8));
    // The brand colour also writes text and icons on cards and the page, so a pale one is darkened here.
    // The app bar and header band keep the exact colour.
    final primary = BrandColors.legible(brand.primary, page);
    final onPrimary = BrandColors.onColor(primary);
    final scheme = ColorScheme.fromSeed(
      seedColor: brand.primary,
      brightness: Brightness.light,
    ).copyWith(
      primary: primary,
      onPrimary: onPrimary,
      primaryContainer: Color.alphaBlend(primary.withValues(alpha: 0.12), Colors.white),
      onPrimaryContainer: primary,
      secondary: primary,
      onSecondary: onPrimary,
      tertiary: brand.accent,
      onTertiary: BrandColors.onColor(brand.accent),
      surface: Colors.white,
      onSurface: const Color(0xFF1F2937),
      onSurfaceVariant: const Color(0xFF56616F),
      outline: const Color(0xFF8391A3),
      outlineVariant: const Color(0xFFDCE3EB),
    );
    // A cool grey page tinted with the brand colour, so white cards clearly stand out from it.
    return _base(scheme, brand).copyWith(
      scaffoldBackgroundColor: page,
    );
  }

  static ThemeData dark([BrandColors brand = BrandColors.defaults]) {
    // In dark mode a lighter tone of the same colour keeps buttons readable.
    final scheme = ColorScheme.fromSeed(
      seedColor: brand.primary,
      brightness: Brightness.dark,
    ).copyWith(
      tertiary: ColorScheme.fromSeed(seedColor: brand.accent, brightness: Brightness.dark).primary,
    );
    // Page darker than the cards, which use surfaceContainer (see _base).
    return _base(scheme, brand).copyWith(scaffoldBackgroundColor: scheme.surfaceContainerLowest);
  }

  static ThemeData _base(ColorScheme scheme, BrandColors brand) {
    final isLight = scheme.brightness == Brightness.light;
    final radius = BorderRadius.circular(12);
    // Start from the platform's own text styles, so titles and buttons keep its font.
    final text = ThemeData(colorScheme: scheme).textTheme;
    final buttonText = text.labelLarge!.copyWith(fontWeight: FontWeight.w600);
    // Buttons use the system primary colour.
    final buttonBg = scheme.primary;
    final buttonFg = scheme.onPrimary;
    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      visualDensity: VisualDensity.standard,
      appBarTheme: AppBarTheme(
        backgroundColor: isLight ? brand.primary : scheme.surface,
        foregroundColor: isLight ? BrandColors.onColor(brand.primary) : scheme.onSurface,
        elevation: 0,
        scrolledUnderElevation: 2,
        centerTitle: false,
        titleTextStyle: text.titleLarge!.copyWith(
          fontSize: 20,
          fontWeight: FontWeight.w700,
          color: isLight ? BrandColors.onColor(brand.primary) : scheme.onSurface,
        ),
      ),
      // Tabs sit on the app bar, so they take its text colour.
      tabBarTheme: TabBarThemeData(
        labelColor: isLight ? BrandColors.onColor(brand.primary) : scheme.onSurface,
        unselectedLabelColor: (isLight ? BrandColors.onColor(brand.primary) : scheme.onSurface).withValues(alpha: 0.8),
        indicatorColor: scheme.tertiary,
        labelStyle: text.titleSmall!.copyWith(fontWeight: FontWeight.w700),
        unselectedLabelStyle: text.titleSmall,
        dividerColor: Colors.transparent,
      ),
      cardTheme: CardThemeData(
        // A soft shadow plus a hairline border lifts cards off the page in both themes.
        elevation: isLight ? 1 : 0,
        shadowColor: const Color(0x2912243E),
        surfaceTintColor: Colors.transparent,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: radius,
          side: BorderSide(color: scheme.outlineVariant.withValues(alpha: isLight ? 1 : 0.8)),
        ),
        color: isLight ? scheme.surface : scheme.surfaceContainer,
        clipBehavior: Clip.antiAlias,
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: buttonBg,
          foregroundColor: buttonFg,
          minimumSize: const Size(64, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
          textStyle: buttonText,
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: buttonBg,
          foregroundColor: buttonFg,
          minimumSize: const Size(64, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: scheme.primary,
          minimumSize: const Size(64, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        ),
      ),
      textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(foregroundColor: scheme.primary)),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: buttonBg,
        foregroundColor: buttonFg,
      ),
      inputDecorationTheme: InputDecorationTheme(
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(10),
          borderSide: BorderSide(color: scheme.outline),
        ),
        filled: true,
        fillColor: isLight ? Colors.white : scheme.surfaceContainerHighest,
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: isLight ? Colors.white : scheme.surfaceContainer,
        surfaceTintColor: Colors.transparent,
        elevation: 3,
        shadowColor: const Color(0x3312243E),
        indicatorColor: scheme.primaryContainer,
        labelTextStyle: WidgetStateProperty.all(
          text.labelMedium!.copyWith(fontSize: 12, fontWeight: FontWeight.w600),
        ),
      ),
      chipTheme: ChipThemeData(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        side: WidgetStateBorderSide.resolveWith(
          (states) => BorderSide(
            color: states.contains(WidgetState.selected) ? scheme.primary : scheme.outlineVariant,
          ),
        ),
        backgroundColor: isLight ? Colors.white : scheme.surfaceContainer,
        selectedColor: scheme.primaryContainer,
        checkmarkColor: scheme.onPrimaryContainer,
      ),
      // Counts use the accent colour, as on the web: red is kept for things that are wrong.
      badgeTheme: BadgeThemeData(
        backgroundColor: scheme.tertiary,
        textColor: scheme.onTertiary,
        textStyle: text.labelSmall!.copyWith(fontSize: 11, fontWeight: FontWeight.w700),
      ),
      dividerTheme: DividerThemeData(color: scheme.outlineVariant.withValues(alpha: 0.6)),
      snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
    );
  }
}
