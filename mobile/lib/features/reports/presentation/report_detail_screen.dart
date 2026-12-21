import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/api/providers.dart';
import '../../../core/format/formatters.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/util/share.dart';
import '../../../core/util/website.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/common.dart';
import '../../../core/widgets/pdf_viewer_screen.dart';
import '../../auth/data/auth_controller.dart';
import '../data/reports_repository.dart';
import '../domain/report_models.dart';
import 'reports_screen.dart';

/// One full report, from the same definition as the web page: its filters, figures, one chart, then each row as a
/// card that opens its record. Wide tables do not fit a phone, so every column is in the PDF / Excel and on the web.
class ReportDetailScreen extends ConsumerStatefulWidget {
  const ReportDetailScreen({super.key, required this.reportKey});
  final String reportKey;

  @override
  ConsumerState<ReportDetailScreen> createState() => _ReportDetailScreenState();
}

class _ReportDetailScreenState extends ConsumerState<ReportDetailScreen> {
  /// Rows shown before "Show all".
  static const _firstRows = 20;

  int? _projectId;
  int? _storeId;
  String _period = '';
  bool _showAll = false;
  String? _downloading;

  ReportQuery get _query => (key: widget.reportKey, projectId: _projectId, storeId: _storeId, period: _period);

  void _filter(VoidCallback change) => setState(() {
    change();
    _showAll = false;
  });

  /// Downloads the file with the chosen filters, then shows it (a PDF opens in the app's own viewer, with Save and
  /// Share; Excel in the phone's spreadsheet app), or hands it to the share sheet.
  Future<void> _export(ReportTable report, String format, {bool share = false}) async {
    setState(() => _downloading = format);
    try {
      final file = await downloadReport(ref.read(apiClientProvider), report, format, _query);
      final dir = await getTemporaryDirectory();
      final name = file.fileName ?? '${report.key}.$format';
      final path = '${dir.path}${Platform.pathSeparator}$name';
      await File(path).writeAsBytes(file.bytes, flush: true);
      final mime = file.contentType.split(';').first;
      if (share) {
        await ref.read(shareFileProvider)(path, mime, report.title);
        return;
      }
      if (file.isPdf) {
        if (!mounted) return;
        await Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => PdfViewerScreen(title: report.title, fileName: name, bytes: file.bytes, path: path),
          ),
        );
        return;
      }
      final result = await OpenFilex.open(path, type: mime);
      if (result.type != ResultType.done && mounted) {
        showSnack(context, 'No app found to open this ${format.toUpperCase()} (${result.message}).', error: true);
      }
    } catch (e) {
      if (mounted) showSnack(context, ApiException.messageOf(e), error: true);
    } finally {
      if (mounted) setState(() => _downloading = null);
    }
  }

  Future<void> _openWeb(ReportTable report) async {
    var ok = false;
    try {
      ok = await ref.read(openLinkProvider)(Uri.parse(report.webUrl));
    } catch (_) {}
    if (!ok && mounted) showSnack(context, 'Could not open the browser.', error: true);
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(reportTableProvider(_query));
    final report = async.value;
    return Scaffold(
      appBar: AppBar(
        title: Text(report?.title ?? 'Report'),
        actions: [
          if (report != null) ...[
            IconButton(
              tooltip: 'View PDF',
              onPressed: _downloading == null ? () => _export(report, 'pdf') : null,
              icon: _downloading == 'pdf'
                  ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Icon(Icons.picture_as_pdf_outlined),
            ),
            PopupMenuButton<String>(
              tooltip: 'More',
              onSelected: (v) => switch (v) {
                'web' => _openWeb(report),
                'share' => _export(report, 'pdf', share: true),
                _ => _export(report, v),
              },
              itemBuilder: (_) => const [
                PopupMenuItem(
                  value: 'share',
                  child: ListTile(leading: Icon(Icons.share_outlined), title: Text('Share PDF')),
                ),
                PopupMenuItem(
                  value: 'xlsx',
                  child: ListTile(leading: Icon(Icons.grid_on), title: Text('Open in Excel')),
                ),
                PopupMenuItem(
                  value: 'web',
                  child: ListTile(leading: Icon(Icons.open_in_browser), title: Text('Full report on the web')),
                ),
              ],
            ),
          ],
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(reportTableProvider(_query).future),
        child: async.when(
          skipLoadingOnReload: true,
          loading: () => const SkeletonList(),
          error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(reportTableProvider(_query))),
          data: (r) => _body(context, r),
        ),
      ),
    );
  }

  Widget _body(BuildContext context, ReportTable r) {
    final f = ref.watch(formattersProvider);
    final theme = Theme.of(context);
    final rows = _showAll ? r.rows : r.rows.take(_firstRows).toList();
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
      children: [
        ResponsiveCenter(
          child: Text(
            [
              r.description,
              if (r.generatedAt != null) 'As of ${f.dateTime(r.generatedAt!.toIso8601String())}.',
            ].join(' '),
            style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
        ),
        if (r.projects.length > 1)
          _filterField<int?>(
            key: const ValueKey('report-project'),
            label: 'Project',
            icon: Icons.apartment_outlined,
            value: _projectId,
            items: {null: 'All projects', for (final p in r.projects) p.id: '${p.code} · ${p.name}'},
            onChanged: (v) => _filter(() => _projectId = v),
          ),
        if (r.stores.length > 1)
          _filterField<int?>(
            key: const ValueKey('report-store'),
            label: 'Store',
            icon: Icons.warehouse_outlined,
            value: _storeId,
            items: {null: 'All stores', for (final s in r.stores) s.id: '${s.code} · ${s.name}'},
            onChanged: (v) => _filter(() => _storeId = v),
          ),
        if (r.periods.isNotEmpty)
          _filterField<String>(
            key: const ValueKey('report-period'),
            label: 'Period',
            icon: Icons.date_range_outlined,
            value: _period,
            items: {for (final p in r.periods) p.key: p.label},
            onChanged: (v) => _filter(() => _period = v ?? ''),
          ),
        if (r.kpis.isNotEmpty) ...[
          const SizedBox(height: 12),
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
                    for (final k in r.kpis)
                      SizedBox(
                        width: w,
                        child: KpiTile(kpi: k, formatters: f),
                      ),
                  ],
                );
              },
            ),
          ),
        ],
        if (r.chart != null && !r.chart!.isEmpty) ...[
          const SizedBox(height: 12),
          ResponsiveCenter(
            child: ChartCard(chart: r.chart!, formatters: f),
          ),
        ],
        const SizedBox(height: 16),
        ResponsiveCenter(
          child: Text(
            r.rows.isEmpty
                ? 'No data for this selection.'
                : '${f.count(r.rows.length)} ${r.rows.length == 1 ? 'row' : 'rows'}',
            style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
        ),
        for (final (i, row) in rows.indexed) ...[
          const SizedBox(height: 8),
          ResponsiveCenter(
            child: _RowCard(report: r, row: row, formatters: f, link: r.links[i]),
          ),
        ],
        if (!_showAll && r.rows.length > _firstRows)
          ResponsiveCenter(
            child: TextButton.icon(
              onPressed: () => setState(() => _showAll = true),
              icon: const Icon(Icons.expand_more),
              label: Text('Show all ${f.count(r.rows.length)}'),
            ),
          ),
        if (r.totals.isNotEmpty && r.rows.length > 1) ...[
          const SizedBox(height: 8),
          ResponsiveCenter(
            child: _TotalsCard(report: r, formatters: f),
          ),
        ],
        if (r.note != null && r.note!.isNotEmpty) ...[
          const SizedBox(height: 16),
          ResponsiveCenter(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(Icons.info_outline, size: 18, color: theme.colorScheme.onSurfaceVariant),
                const SizedBox(width: 8),
                Expanded(child: Text(r.note!, style: theme.textTheme.bodySmall)),
              ],
            ),
          ),
        ],
        const SizedBox(height: 16),
        ResponsiveCenter(
          child: Text(
            'Every column is in the PDF and Excel files and on the web page.',
            textAlign: TextAlign.center,
            style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
          ),
        ),
      ],
    );
  }

  /// One filter: a dropdown the width of the content, above the figures.
  Widget _filterField<T>({
    required Key key,
    required String label,
    required IconData icon,
    required T value,
    required Map<T, String> items,
    required ValueChanged<T?> onChanged,
  }) => Padding(
    padding: const EdgeInsets.only(top: 12),
    child: ResponsiveCenter(
      child: DropdownButtonFormField<T>(
        key: key,
        initialValue: value,
        isExpanded: true,
        decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon)),
        items: [
          for (final e in items.entries)
            DropdownMenuItem<T>(
              value: e.key,
              child: Text(e.value, overflow: TextOverflow.ellipsis),
            ),
        ],
        onChanged: onChanged,
      ),
    ),
  );
}

/// WARN / OVER / LOW ... as on the web's badges.
Tone badgeTone(String v) => switch (v.toUpperCase()) {
  'OVER' || 'LOW' || 'LOSS' || 'POOR' || 'ORDER NOW' => Tone.rejected,
  'WARN' || 'NEAR' || 'FAIR' || 'ORDER SOON' || 'NOT IN BOQ' || 'ON_HOLD' || 'ON HOLD' => Tone.pending,
  'OK' || 'GOOD' || 'GAIN' || 'ACTIVE' || 'OPEN' => Tone.approved,
  'NEW' || 'COMPLETED' || 'CLOSED' || 'CANCELLED' || 'ARCHIVED' => Tone.muted,
  _ => Tone.pending,
};

String _badgeLabel(String v) =>
    v == v.toLowerCase() ? '${v[0].toUpperCase()}${v.substring(1).replaceAll('_', ' ')}' : v;

class _RowCard extends StatelessWidget {
  const _RowCard({required this.report, required this.row, required this.formatters, this.link});
  final ReportTable report;
  final List<Object?> row;
  final Formatters formatters;

  /// The record's screen in the app (e.g. `/item/5`); the card opens it when set.
  final String? link;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final spec = report.card;
    String text(int? i) => i == null || i >= row.length ? '' : report.cell(formatters, row, i);
    final badge = text(spec.badge);
    final status = text(spec.status);
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: link == null ? null : () => context.push(link!),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          text(spec.title),
                          style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                        ),
                        if (text(spec.subtitle).isNotEmpty || status.isNotEmpty)
                          Text(
                            [
                              text(spec.subtitle),
                              if (status.isNotEmpty) _badgeLabel(status),
                            ].where((s) => s.isNotEmpty).join(' · '),
                            style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                          ),
                      ],
                    ),
                  ),
                  if (badge.isNotEmpty) ...[
                    const SizedBox(width: 8),
                    StatusBadge(label: _badgeLabel(badge), tone: badgeTone(badge), dense: true),
                  ],
                  if (link != null) ...[
                    const SizedBox(width: 4),
                    Icon(Icons.chevron_right, size: 20, color: theme.colorScheme.onSurfaceVariant),
                  ],
                ],
              ),
              if (spec.figures.isNotEmpty) ...[
                const SizedBox(height: 10),
                _Figures(
                  pairs: [
                    for (final i in spec.figures)
                      if (i < report.columns.length) (report.columns[i].label, text(i)),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _TotalsCard extends StatelessWidget {
  const _TotalsCard({required this.report, required this.formatters});
  final ReportTable report;
  final Formatters formatters;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final shown = report.card.figures.where(report.totals.containsKey).toList();
    final columns = shown.isEmpty ? report.totals.keys.toList() : shown;
    return Card(
      color: theme.colorScheme.surfaceContainerHighest,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Total', style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 10),
            _Figures(
              pairs: [
                for (final i in columns)
                  (
                    report.columns[i].label,
                    report.columns[i].kind == ColumnKind.money
                        ? formatters.money(report.totals[i])
                        : formatters.qty(report.totals[i]),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Label over value, two per line on a phone.
class _Figures extends StatelessWidget {
  const _Figures({required this.pairs});
  final List<(String, String)> pairs;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return LayoutBuilder(
      builder: (context, c) {
        final columns = c.maxWidth >= 520 ? 4 : 2;
        const gap = 12.0;
        final w = (c.maxWidth - gap * (columns - 1)) / columns;
        return Wrap(
          spacing: gap,
          runSpacing: 8,
          children: [
            for (final (label, value) in pairs)
              SizedBox(
                width: w,
                child: Semantics(
                  label: '$label: $value',
                  excludeSemantics: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.labelSmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                      ),
                      Text(
                        value,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w700),
                      ),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}
