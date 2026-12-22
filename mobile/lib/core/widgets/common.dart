import 'package:flutter/material.dart';

import '../api/api_exception.dart';
import '../layout/responsive.dart';
import '../theme/app_theme.dart';

/// Coloured pill for `status_tone` badges.
class StatusBadge extends StatelessWidget {
  const StatusBadge({super.key, required this.label, required this.tone, this.dense = false});

  StatusBadge.status({super.key, required this.label, required String? statusTone, this.dense = false})
      : tone = toneFromStatus(statusTone);

  final String label;
  final Tone tone;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final c = ToneColors.of(tone, Theme.of(context).brightness);
    return Semantics(
      label: 'Status: $label',
      excludeSemantics: true,
      child: Container(
        padding: EdgeInsets.symmetric(horizontal: dense ? 8 : 10, vertical: dense ? 2 : 4),
        decoration: BoxDecoration(
          color: c.background,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: c.foreground.withValues(alpha: 0.18)),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 6,
              height: 6,
              decoration: BoxDecoration(color: c.foreground, shape: BoxShape.circle),
            ),
            const SizedBox(width: 6),
            Flexible(
              child: Text(
                label,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(color: c.foreground, fontWeight: FontWeight.w600, fontSize: dense ? 12 : 13),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Plain number on its tone colour, beside a section heading.
class CountPill extends StatelessWidget {
  const CountPill(this.count, {super.key, this.tone = Tone.gold});
  final String count;
  final Tone tone;

  @override
  Widget build(BuildContext context) {
    final c = ToneColors.of(tone, Theme.of(context).brightness);
    return Container(
      constraints: const BoxConstraints(minWidth: 26),
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(color: c.background, borderRadius: BorderRadius.circular(20)),
      child: Text(
        count,
        textAlign: TextAlign.center,
        style: TextStyle(color: c.foreground, fontWeight: FontWeight.w700, fontSize: 13),
      ),
    );
  }
}

/// Record number with its status badge at the right edge; the badge drops below when the two do not fit
/// (long status, narrow phone or large text).
class TitleWithBadge extends StatelessWidget {
  const TitleWithBadge({super.key, required this.title, this.badge});
  final Widget title;
  final Widget? badge;

  @override
  Widget build(BuildContext context) => SizedBox(
        width: double.infinity,
        child: Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: 8,
          runSpacing: 4,
          children: [title, ?badge],
        ),
      );
}

/// Icon on a soft square, for menu rows, figures and the work list.
class IconTile extends StatelessWidget {
  const IconTile(this.icon, {super.key, this.tone = Tone.navy, this.size = 40});
  final IconData icon;
  final Tone tone;
  final double size;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = ToneColors.of(tone, theme.brightness);
    // The neutral tile follows the system colour from Settings > Appearance.
    final brand = tone == Tone.navy;
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: brand ? theme.colorScheme.primary.withValues(alpha: 0.1) : c.background,
        borderRadius: BorderRadius.circular(size * 0.25),
      ),
      child: Icon(icon, size: size * 0.52, color: brand ? theme.colorScheme.primary : c.foreground),
    );
  }
}

/// Constrains content width on tablets and centres it.
class ResponsiveCenter extends StatelessWidget {
  const ResponsiveCenter({super.key, required this.child, this.maxWidth = ContentWidth.reading});
  final Widget child;
  final double maxWidth;

  @override
  Widget build(BuildContext context) => Center(
        heightFactor: 1, // never expand vertically (used in bottom bars and list items)
        child: ConstrainedBox(constraints: BoxConstraints(maxWidth: maxWidth), child: child),
      );
}

/// Coloured band that continues the app bar down behind the top of a screen, with rounded
/// bottom corners, so headline content sits on the brand colour and cards below stand out.
class BrandHeader extends StatelessWidget {
  const BrandHeader({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.fromLTRB(16, 8, 16, 24),
    this.maxWidth = ContentWidth.reading,
  });
  final Widget child;
  final EdgeInsets padding;

  /// Width of the content on the band, to line up with the page below it.
  final double maxWidth;

  static bool _light(BuildContext context) => Theme.of(context).brightness == Brightness.light;

  /// Text colour on the band.
  static Color foreground(BuildContext context) =>
      Theme.of(context).appBarTheme.foregroundColor ?? Theme.of(context).colorScheme.onSurface;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final light = _light(context);
    final band = Theme.of(context).appBarTheme.backgroundColor ?? scheme.primary;
    final top = light ? band : scheme.surface;
    final bottom = light ? Color.lerp(band, Colors.white, 0.09)! : scheme.surfaceContainerHigh;
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [top, bottom]),
        borderRadius: const BorderRadius.vertical(bottom: Radius.circular(20)),
      ),
      padding: padding,
      child: ResponsiveCenter(maxWidth: maxWidth, child: SizedBox(width: double.infinity, child: child)),
    );
  }
}

/// Full-area message with an icon; scrollable so pull-to-refresh works.
class MessageView extends StatelessWidget {
  const MessageView({
    super.key,
    required this.icon,
    required this.title,
    this.message,
    this.action,
    this.scrollable = true,
  });

  final IconData icon;
  final String title;
  final String? message;
  final Widget? action;
  final bool scrollable;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final content = Padding(
      padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 48),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 88,
            height: 88,
            decoration: BoxDecoration(
              color: theme.colorScheme.primary.withValues(alpha: 0.08),
              shape: BoxShape.circle,
            ),
            child: Icon(icon, size: 40, color: theme.colorScheme.primary),
          ),
          const SizedBox(height: 16),
          Text(
            title,
            style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
            textAlign: TextAlign.center,
          ),
          if (message != null) ...[
            const SizedBox(height: 8),
            Text(
              message!,
              style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
              textAlign: TextAlign.center,
            ),
          ],
          if (action != null) ...[const SizedBox(height: 20), action!],
        ],
      ),
    );
    if (!scrollable) return Center(child: content);
    return LayoutBuilder(
      builder: (context, constraints) => SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: ConstrainedBox(
          constraints: BoxConstraints(minHeight: constraints.maxHeight),
          child: Center(child: content),
        ),
      ),
    );
  }
}

class ErrorView extends StatelessWidget {
  const ErrorView({super.key, required this.error, this.onRetry, this.scrollable = true});
  final Object error;
  final VoidCallback? onRetry;
  final bool scrollable;

  @override
  Widget build(BuildContext context) {
    final api = error is ApiException ? error as ApiException : null;
    final offline = api?.kind == ApiErrorKind.network || api?.kind == ApiErrorKind.timeout;
    return MessageView(
      scrollable: scrollable,
      icon: offline ? Icons.cloud_off_outlined : Icons.error_outline,
      title: offline ? 'You appear to be offline' : 'Could not load',
      message: ApiException.messageOf(error),
      action: onRetry == null
          ? null
          : FilledButton.icon(onPressed: onRetry, icon: const Icon(Icons.refresh), label: const Text('Try again')),
    );
  }
}

class EmptyView extends StatelessWidget {
  const EmptyView({super.key, required this.title, this.message, this.icon = Icons.inbox_outlined, this.action});
  final String title;
  final String? message;
  final IconData icon;
  final Widget? action;

  @override
  Widget build(BuildContext context) => MessageView(icon: icon, title: title, message: message, action: action);
}

/// Pulsing grey placeholder used for skeleton loading.
class Skeleton extends StatefulWidget {
  const Skeleton({super.key, this.width, this.height = 14, this.radius = 6});
  final double? width;
  final double height;
  final double radius;

  @override
  State<Skeleton> createState() => _SkeletonState();
}

class _SkeletonState extends State<Skeleton> with SingleTickerProviderStateMixin {
  late final AnimationController _c =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 900))..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final base = Theme.of(context).colorScheme.surfaceContainerHighest;
    return FadeTransition(
      opacity: Tween(begin: 0.45, end: 1.0).animate(_c),
      child: Container(
        width: widget.width,
        height: widget.height,
        decoration: BoxDecoration(color: base, borderRadius: BorderRadius.circular(widget.radius)),
      ),
    );
  }
}

/// A list of card-shaped skeletons.
class SkeletonList extends StatelessWidget {
  const SkeletonList({super.key, this.count = 6});
  final int count;

  @override
  Widget build(BuildContext context) => Semantics(
        label: 'Loading',
        child: ListView.separated(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          itemCount: count,
          separatorBuilder: (_, _) => const SizedBox(height: 12),
          itemBuilder: (_, _) => const ResponsiveCenter(
            child: Card(
            child: Padding(
              padding: EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(children: [Skeleton(width: 110), Spacer(), Skeleton(width: 70, height: 20, radius: 10)]),
                  SizedBox(height: 12),
                  Skeleton(width: 220),
                  SizedBox(height: 8),
                  Skeleton(width: 160, height: 12),
                ],
              ),
            ),
          ),
          ),
        ),
      );
}

/// Label above value, used in detail headers.
class InfoField extends StatelessWidget {
  const InfoField({super.key, required this.label, required this.value, this.icon});
  final String label;
  final String value;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Semantics(
      label: '$label: $value',
      excludeSemantics: true,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (icon != null) ...[
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Icon(icon, size: 18, color: theme.colorScheme.onSurfaceVariant),
            ),
            const SizedBox(width: 10),
          ],
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                const SizedBox(height: 2),
                Text(value, style: theme.textTheme.bodyLarge),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.trailing, this.icon});
  final String text;
  final IconData? icon;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(4, 20, 4, 8),
        child: Row(
          children: [
            if (icon != null) ...[
              Icon(icon, size: 20, color: Theme.of(context).colorScheme.primary),
              const SizedBox(width: 8),
            ],
            Expanded(
              child: Semantics(
                header: true,
                child: Text(
                  text,
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
                ),
              ),
            ),
            ?trailing,
          ],
        ),
      );
}

/// Keeps a list screen's main button clear of the page numbers at the bottom of the list ([Pager]).
class AbovePagerFabLocation extends StandardFabLocation with FabEndOffsetX, FabFloatOffsetY {
  const AbovePagerFabLocation();
  static const pagerHeight = 52.0;

  @override
  double getOffsetY(ScaffoldPrelayoutGeometry scaffoldGeometry, double adjustment) =>
      super.getOffsetY(scaffoldGeometry, adjustment) - pagerHeight;
}

/// Horizontally scrolling single-select filter chips.
class FilterChipsBar<T> extends StatelessWidget {
  const FilterChipsBar({super.key, required this.options, required this.selected, required this.onSelected});
  final List<(T, String)> options;
  final T selected;
  final ValueChanged<T> onSelected;

  /// Grows with the phone's text size so the chips are never cut off.
  static double barHeight(BuildContext context) => 28 + MediaQuery.textScalerOf(context).scale(20);

  @override
  Widget build(BuildContext context) => SizedBox(
        height: barHeight(context),
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
          itemCount: options.length,
          separatorBuilder: (_, _) => const SizedBox(width: 8),
          itemBuilder: (context, i) {
            final (value, label) = options[i];
            return ChoiceChip(
              label: Text(label),
              selected: value == selected,
              onSelected: (_) => onSelected(value),
            );
          },
        ),
      );
}

void showSnack(BuildContext context, String message, {bool error = false}) {
  final messenger = ScaffoldMessenger.maybeOf(context);
  if (messenger == null) return;
  final scheme = Theme.of(context).colorScheme;
  messenger
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(
      content: Text(message),
      backgroundColor: error ? scheme.error : null,
    ));
}

Future<bool> confirmDialog(
  BuildContext context, {
  required String title,
  required String message,
  String confirmLabel = 'Confirm',
  bool destructive = false,
}) async {
  final result = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title),
      content: Text(message),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Back')),
        FilledButton(
          style: destructive ? FilledButton.styleFrom(backgroundColor: Theme.of(context).colorScheme.error) : null,
          onPressed: () => Navigator.pop(context, true),
          child: Text(confirmLabel),
        ),
      ],
    ),
  );
  return result ?? false;
}

/// Asks for a (required) rejection reason. Returns null when cancelled.
Future<String?> askReason(BuildContext context, {String title = 'Reject', String hint = 'Reason for rejecting', String confirmLabel = 'Reject'}) {
  return showDialog<String>(context: context, builder: (_) => _ReasonDialog(title: title, hint: hint, confirmLabel: confirmLabel));
}

class _ReasonDialog extends StatefulWidget {
  const _ReasonDialog({required this.title, required this.hint, required this.confirmLabel});
  final String title;
  final String hint;
  final String confirmLabel;

  @override
  State<_ReasonDialog> createState() => _ReasonDialogState();
}

class _ReasonDialogState extends State<_ReasonDialog> {
  final _form = GlobalKey<FormState>();
  final _text = TextEditingController();

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: Text(widget.title),
        content: Form(
          key: _form,
          child: TextFormField(
            controller: _text,
            autofocus: true,
            maxLines: 4,
            minLines: 2,
            maxLength: 500,
            textCapitalization: TextCapitalization.sentences,
            decoration: InputDecoration(labelText: widget.hint),
            validator: (v) => (v ?? '').trim().isEmpty ? 'A reason is required' : null,
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Theme.of(context).colorScheme.error),
            onPressed: () {
              if (_form.currentState!.validate()) Navigator.pop(context, _text.text.trim());
            },
            child: Text(widget.confirmLabel),
          ),
        ],
      );
}

/// Explains a 409 (record changed / action no longer allowed) before reloading.
Future<void> showConflictDialog(BuildContext context, String message) => showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        icon: const Icon(Icons.sync_problem),
        title: const Text('This record changed'),
        content: Text('$message\n\nThe latest version will be loaded so you can review it again.'),
        actions: [FilledButton(onPressed: () => Navigator.pop(context), child: const Text('Reload'))],
      ),
    );
