import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/collapsible.dart';
import '../../../core/widgets/common.dart';
import '../../auth/data/auth_controller.dart';
import '../data/reports_repository.dart';
import '../domain/report_models.dart';

class ReportsScreen extends ConsumerWidget {
  const ReportsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final days = ref.watch(reportPeriodProvider);
    final summary = ref.watch(reportSummaryProvider(days));

    return Scaffold(
      appBar: AppBar(title: const Text('Reports')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: ResponsiveCenter(
              child: SizedBox(
                width: double.infinity,
                child: SegmentedButton<int>(
                  showSelectedIcon: false,
                  style: const ButtonStyle(visualDensity: VisualDensity.compact),
                  segments: [
                    for (final (d, label) in reportPeriods)
                      ButtonSegment(
                        value: d,
                        label: FittedBox(fit: BoxFit.scaleDown, child: Text(label, maxLines: 1)),
                      ),
                  ],
                  selected: {days},
                  onSelectionChanged: (s) => ref.read(reportPeriodProvider.notifier).set(s.first),
                ),
              ),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(reportSummaryProvider(days).future),
              child: summary.when(
                skipLoadingOnRefresh: true,
                loading: () => const SkeletonList(count: 4),
                error: (e, _) => e is ApiException && e.statusCode == 404
                    ? const MessageView(
                        icon: Icons.update,
                        title: 'Reports are not available yet',
                        message: 'Ask your administrator to update the server to the latest version.',
                      )
                    : ErrorView(error: e, onRetry: () => ref.invalidate(reportSummaryProvider(days))),
                data: (s) => _ReportsBody(summary: s),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ReportsBody extends ConsumerStatefulWidget {
  const _ReportsBody({required this.summary});
  final ReportSummary summary;

  @override
  ConsumerState<_ReportsBody> createState() => _ReportsBodyState();
}

class _ReportsBodyState extends ConsumerState<_ReportsBody> {
  /// Charts open on arrival; the rest fold to a row of figures.
  static const _openByDefault = 2;
  bool _allExpanded = false;
  int _epoch = 0;

  @override
  Widget build(BuildContext context) {
    final summary = widget.summary;
    final f = ref.watch(formattersProvider);
    final list = ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 32),
      children: [
        if (summary.kpis.isNotEmpty)
          ResponsiveCenter(
            child: LayoutBuilder(
              builder: (context, c) {
                final columns = c.maxWidth >= 600 ? 4 : 2;
                const gap = 10.0;
                final w = (c.maxWidth - gap * (columns - 1)) / columns;
                return Wrap(
                  spacing: gap,
                  runSpacing: gap,
                  children: [
                    for (final k in summary.kpis)
                      SizedBox(
                        width: w,
                        child: KpiTile(kpi: k, formatters: f),
                      ),
                  ],
                );
              },
            ),
          ),
        if (summary.charts.isNotEmpty)
          ResponsiveCenter(
            child: Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      'Charts',
                      style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                    ),
                  ),
                  TextButton.icon(
                    style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
                    onPressed: () => setState(() {
                      _allExpanded = !_allExpanded;
                      _epoch++;
                    }),
                    icon: Icon(_allExpanded ? Icons.unfold_less : Icons.unfold_more, size: 18),
                    label: Text(_allExpanded ? 'Collapse all' : 'Expand all'),
                  ),
                ],
              ),
            ),
          ),
        for (var i = 0; i < summary.charts.length; i++) ...[
          const SizedBox(height: 8),
          ResponsiveCenter(
            child: ChartCard(
              key: ValueKey('report-chart-${summary.charts[i].key}'),
              chart: summary.charts[i],
              formatters: f,
              collapsible: true,
              initiallyExpanded: i < _openByDefault,
            ),
          ),
        ],
        const _CatalogSection(),
        const SizedBox(height: 16),
        ResponsiveCenter(
          child: Text(
            'Figures cover what you are allowed to see. Reports not listed here are on the web app.',
            textAlign: TextAlign.center,
            style: Theme.of(
              context,
            ).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
          ),
        ),
      ],
    );
    return ExpandAllScope(expanded: _allExpanded, epoch: _epoch, child: list);
  }
}

/// Each report's icon, as on the web's landing page; a new report falls back to a table.
IconData _reportIcon(String key) => switch (key) {
  'stock' => Icons.inventory_2_outlined,
  'movements' => Icons.swap_horiz,
  'pending' => Icons.hourglass_empty,
  'commitments' => Icons.assignment_outlined,
  'project-cost' => Icons.account_balance_wallet_outlined,
  'cost-codes' => Icons.account_tree_outlined,
  'boq' => Icons.checklist,
  'issued' => Icons.local_shipping_outlined,
  'expenses' => Icons.payments_outlined,
  'wastage' => Icons.warning_amber_outlined,
  'shrinkage' => Icons.trending_down,
  'suppliers' => Icons.star_half_outlined,
  'reorder' => Icons.add_shopping_cart,
  _ => Icons.table_chart_outlined,
};

/// Full reports the user may open (same definitions as the web), grouped as on the web. Hidden when there are none.
class _CatalogSection extends ConsumerWidget {
  const _CatalogSection();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final catalog = ref.watch(reportCatalogProvider).value;
    if (catalog == null || catalog.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context);
    return ResponsiveCenter(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const SizedBox(height: 16),
          Text('Detailed reports', style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
          for (final g in catalog.groups) ...[
            Padding(
              padding: const EdgeInsets.only(top: 10, bottom: 4),
              child: Text(
                g.name,
                style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
              ),
            ),
            Card(
              child: Column(
                children: [
                  for (final r in g.reports)
                    ListTile(
                      leading: Icon(_reportIcon(r.key)),
                      title: Text(r.title),
                      subtitle: Text(r.description, maxLines: 2, overflow: TextOverflow.ellipsis),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/reports/${r.key}'),
                    ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// Headline number with a coloured accent: used on Reports and Home.
class KpiTile extends StatelessWidget {
  const KpiTile({super.key, required this.kpi, required this.formatters});
  final ReportKpi kpi;
  final Formatters formatters;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = ToneColors.of(toneFromCard(kpi.tone), theme.brightness);
    final value = kpi.format.format(formatters, kpi.value);
    return Semantics(
      label: '${kpi.label}: $value',
      excludeSemantics: true,
      child: Card(
        child: Container(
          padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
          decoration: BoxDecoration(
            border: Border(left: BorderSide(color: c.foreground, width: 3)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                kpi.label,
                style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
              const SizedBox(height: 4),
              FittedBox(
                fit: BoxFit.scaleDown,
                alignment: Alignment.centerLeft,
                child: Text(
                  value,
                  maxLines: 1,
                  style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
