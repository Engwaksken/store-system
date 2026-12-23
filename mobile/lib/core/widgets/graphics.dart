import 'package:flutter/material.dart';

import '../theme/app_theme.dart';
import 'charts.dart';

/// Where a step stands: reached, the one it is at now, sent back, or still to come.
enum StepStatus { done, current, back, next }

/// Status progress line: four across, or one below the other when the text is too large for that.
class StepLine extends StatelessWidget {
  const StepLine({super.key, required this.steps});
  final List<(String, StepStatus)> steps;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, c) {
      final across = c.maxWidth / MediaQuery.textScalerOf(context).scale(1) >= 62 * steps.length;
      final children = [for (final (i, s) in steps.indexed) _step(context, i, s, across: across)];
      return across
          ? Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [for (final s in children) Expanded(child: s)],
            )
          : Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 8, children: children);
    },
  );

  Widget _step(BuildContext context, int i, (String, StepStatus) step, {required bool across}) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final (label, state) = step;
    final ok = ToneColors.of(Tone.approved, theme.brightness).foreground;
    final reached = state != StepStatus.next;
    final color = state == StepStatus.back ? scheme.error : ok;
    final onColor = BrandColors.onColor(color);
    final dot = Container(
      width: 28,
      height: 28,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: reached ? color : null,
        border: reached ? null : Border.all(color: scheme.outline, width: 1.5),
        boxShadow: state == StepStatus.current || state == StepStatus.back
            ? [BoxShadow(color: color.withValues(alpha: 0.25), spreadRadius: 4)]
            : null,
      ),
      child: Center(
        child: reached
            ? Icon(
                state == StepStatus.back
                    ? Icons.undo
                    : (state == StepStatus.current && label == 'Draft' ? Icons.edit : Icons.check),
                size: 16,
                color: onColor,
              )
            : Text(
                '${i + 1}',
                textScaler: TextScaler.noScaling,
                style: theme.textTheme.labelMedium?.copyWith(color: scheme.onSurfaceVariant),
              ),
      ),
    );
    final text = Text(
      label,
      maxLines: 2,
      overflow: TextOverflow.ellipsis,
      textAlign: across ? TextAlign.center : TextAlign.start,
      style: theme.textTheme.labelMedium?.copyWith(
        color: state == StepStatus.back ? scheme.error : (reached ? scheme.onSurface : scheme.onSurfaceVariant),
        fontWeight: state == StepStatus.current || state == StepStatus.back ? FontWeight.w700 : FontWeight.w500,
      ),
    );
    Widget link(bool show, bool green, EdgeInsets margin) => Expanded(
      child: Container(
        height: 2.5,
        margin: margin,
        color: !show ? Colors.transparent : (green ? ok : scheme.outlineVariant),
      ),
    );
    return Semantics(
      container: true,
      label:
          'Step ${i + 1} of ${steps.length}: $label, ${switch (state) {
            StepStatus.done => 'done',
            StepStatus.current => 'now',
            StepStatus.back => 'sent back',
            StepStatus.next => 'not yet',
          }}',
      excludeSemantics: true,
      child: across
          ? Column(
              children: [
                Row(
                  children: [
                    link(i > 0, reached, const EdgeInsets.only(right: 7)),
                    dot,
                    link(i < steps.length - 1, i < steps.length - 1 && steps[i + 1].$2 != StepStatus.next, const EdgeInsets.only(left: 7)),
                  ],
                ),
                const SizedBox(height: 8),
                text,
              ],
            )
          : Row(
              children: [
                dot,
                const SizedBox(width: 12),
                Expanded(child: text),
              ],
            ),
    );
  }
}

/// Colours of [MaterialBar]: one blue in two strengths for used and left, the error colour (hatched) for missing.
class _BarColors {
  _BarColors(ThemeData t)
    : used = ChartColors.single(t.brightness),
      left = t.brightness == Brightness.light ? const Color(0xFFC5DCF6) : const Color(0xFF2C4A6E),
      missing = t.colorScheme.error;
  final Color used;
  final Color left;
  final Color missing;
}

/// What was on site as one bar: used, left, and (hatched) what a count could not find.
/// A drawing only: the exact figures always stand beside it as text.
class MaterialBar extends StatelessWidget {
  const MaterialBar({super.key, required this.available, required this.used, this.left});
  final double available;
  final double used;

  /// Counted or calculated balance; by default what is not used.
  final double? left;

  @override
  Widget build(BuildContext context) {
    final u = used < 0 ? 0.0 : used;
    final l = left ?? available - u;
    final rest = l < 0 ? 0.0 : l;
    final gap = available - u - rest;
    return ExcludeSemantics(
      child: SizedBox(
        height: 9,
        width: double.infinity,
        child: CustomPaint(painter: _BarPainter([u, rest, gap < 0 ? 0.0 : gap], _BarColors(Theme.of(context)))),
      ),
    );
  }
}

class _BarPainter extends CustomPainter {
  const _BarPainter(this.parts, this.colors);
  final List<double> parts;
  final _BarColors colors;

  @override
  void paint(Canvas canvas, Size size) {
    final shown = parts.where((p) => p > 0).length;
    if (shown == 0) return;
    final total = parts.reduce((a, b) => a + b);
    const gap = 2.0, least = 4.0; // a small part stays visible
    final room = size.width - gap * (shown - 1) - least * shown;
    canvas.clipRRect(RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(4)));
    var x = 0.0;
    for (final (i, p) in parts.indexed) {
      if (p <= 0) continue;
      final rect = Rect.fromLTWH(x, 0, least + room * p / total, size.height);
      if (i < 2) {
        canvas.drawRect(rect, Paint()..color = i == 0 ? colors.used : colors.left);
      } else {
        final line = Paint()
          ..color = colors.missing
          ..strokeWidth = 2.5;
        canvas
          ..save()
          ..clipRect(rect)
          ..drawRect(rect, Paint()..color = colors.missing.withValues(alpha: 0.18));
        for (var h = rect.left - size.height; h < rect.right; h += 6) {
          canvas.drawLine(Offset(h, size.height), Offset(h + size.height, 0), line);
        }
        canvas.restore();
      }
      x = rect.right + gap;
    }
  }

  @override
  bool shouldRepaint(_BarPainter old) =>
      old.parts[0] != parts[0] ||
      old.parts[1] != parts[1] ||
      old.parts[2] != parts[2] ||
      old.colors.used != colors.used;
}

/// What the colours of [MaterialBar] mean, once above a list of them.
class MaterialBarLegend extends StatelessWidget {
  const MaterialBarLegend({super.key});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = _BarColors(theme);
    Widget key(Color color, String label) => Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 12,
          height: 12,
          decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(3)),
        ),
        const SizedBox(width: 6),
        Flexible(child: Text(label, style: theme.textTheme.bodySmall)),
      ],
    );
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 0, 4, 10),
      child: Wrap(
        spacing: 16,
        runSpacing: 4,
        children: [key(c.used, 'Used'), key(c.left, 'Left on site'), key(c.missing, 'Missing in the count')],
      ),
    );
  }
}
