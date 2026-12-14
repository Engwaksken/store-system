import 'package:flutter/material.dart';

/// Material 3 window size classes, read from the window width.
///
/// * compact: phones in portrait (< 600)
/// * medium: large phones in landscape, small tablets and foldables (600–839)
/// * expanded: tablets (840–1199)
/// * large: large tablets in landscape and desktops (>= 1200)
enum WindowSize {
  compact,
  medium,
  expanded,
  large;

  static WindowSize ofWidth(double width) => width >= 1200
      ? large
      : width >= 840
      ? expanded
      : width >= 600
      ? medium
      : compact;

  static WindowSize of(BuildContext context) => ofWidth(MediaQuery.sizeOf(context).width);

  bool get isCompact => this == compact;
  bool operator >=(WindowSize other) => index >= other.index;
  bool operator <(WindowSize other) => index < other.index;
}

/// Widths content is held to, so lines and cards never stretch across a whole tablet.
abstract final class ContentWidth {
  /// Forms and other single-column content that is read top to bottom.
  static const form = 640.0;

  /// Detail pages and single-column lists.
  static const reading = 840.0;

  /// Lists shown as a grid of cards, and dashboards.
  static const wide = 1360.0;

  /// The narrowest a card in a grid gets before the grid drops a column.
  static const minCard = 320.0;
}

/// Side padding for page content: more room around it on bigger screens.
double pagePadding(BuildContext context) => switch (WindowSize.of(context)) {
  WindowSize.compact => 16,
  WindowSize.medium => 20,
  _ => 24,
};

/// How many columns of cards fit in [width], each at least [minWidth] wide (1 to [max]).
int gridColumns(double width, {double minWidth = ContentWidth.minCard, int max = 3, double gap = 12}) {
  final n = ((width + gap) / (minWidth + gap)).floor();
  return n.clamp(1, max);
}

/// Lays [children] out in rows of [columns], each row as tall as its tallest card.
/// Used instead of a grid with fixed tile heights, since card heights depend on their content
/// and the phone's text size.
class ResponsiveGrid extends StatelessWidget {
  const ResponsiveGrid({
    super.key,
    required this.children,
    this.minChildWidth = ContentWidth.minCard,
    this.maxColumns = 3,
    this.spacing = 12,
    this.runSpacing = 12,
    this.stretch = false,
  });

  final List<Widget> children;
  final double minChildWidth;
  final int maxColumns;
  final double spacing;
  final double runSpacing;

  /// Cards in a row share the row's height, so their bottoms line up. Only for cards without a
  /// LayoutBuilder inside (intrinsic sizing cannot measure one).
  final bool stretch;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, c) {
      final columns = gridColumns(c.maxWidth, minWidth: minChildWidth, max: maxColumns, gap: spacing);
      if (columns == 1) {
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (i, child) in children.indexed) ...[if (i > 0) SizedBox(height: runSpacing), child],
          ],
        );
      }
      final rows = <Widget>[];
      for (var start = 0; start < children.length; start += columns) {
        if (start > 0) rows.add(SizedBox(height: runSpacing));
        final row = Row(
          crossAxisAlignment: stretch ? CrossAxisAlignment.stretch : CrossAxisAlignment.start,
          children: [
            for (var i = start; i < start + columns; i++) ...[
              if (i > start) SizedBox(width: spacing),
              Expanded(child: i < children.length ? children[i] : const SizedBox.shrink()),
            ],
          ],
        );
        rows.add(stretch ? IntrinsicHeight(child: row) : row);
      }
      return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows);
    },
  );
}

/// Two columns side by side when there is room ([breakpoint] wide), else one above the other.
/// The [start] column takes [startFlex] of the width.
class TwoPane extends StatelessWidget {
  const TwoPane({
    super.key,
    required this.start,
    required this.end,
    this.breakpoint = 900,
    this.startFlex = 3,
    this.endFlex = 2,
    this.gap = 20,
  });

  final Widget start;
  final Widget end;
  final double breakpoint;
  final int startFlex;
  final int endFlex;
  final double gap;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, c) {
      if (c.maxWidth < breakpoint) {
        return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [start, end]);
      }
      return Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(flex: startFlex, child: start),
          SizedBox(width: gap),
          Expanded(flex: endFlex, child: end),
        ],
      );
    },
  );
}
