import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/util/data_revision.dart';
import '../../../core/widgets/common.dart';
import '../../../core/widgets/paged_list_view.dart';
import '../../auth/data/auth_controller.dart';
import '../data/site_reports_repository.dart';
import '../domain/site_report_models.dart';

class SiteReportsScreen extends ConsumerStatefulWidget {
  const SiteReportsScreen({super.key, this.initialStatus});
  final String? initialStatus;

  @override
  ConsumerState<SiteReportsScreen> createState() => _SiteReportsScreenState();
}

class _SiteReportsScreenState extends ConsumerState<SiteReportsScreen> {
  final _controller = PagedListController();
  late String? _status = widget.initialStatus;
  String? _type;
  String _q = '';

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(dataRevisionProvider, (_, _) => _controller.refresh());
    final repo = ref.watch(siteReportsRepositoryProvider);
    final canCreate = ref.watch(currentUserProvider)?.can.createSiteReport ?? false;
    return Scaffold(
      appBar: AppBar(title: const Text('Site reports')),
      floatingActionButtonLocation: const AbovePagerFabLocation(),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(
              onPressed: () => context.push('/site-reports/new'),
              icon: const Icon(Icons.add),
              label: const Text('New report'),
            )
          : null,
      body: Column(
        children: [
          SearchField(hint: 'Search number or words in the report', onChanged: (v) => setState(() => _q = v)),
          FilterChipsBar<String?>(
            options: SiteReportFilters.types,
            selected: _type,
            onSelected: (v) => setState(() => _type = v),
          ),
          FilterChipsBar<String?>(
            options: SiteReportFilters.statuses,
            selected: _status,
            onSelected: (v) => setState(() => _status = v),
          ),
          Expanded(
            child: PagedListView<SiteReportSummary>(
              controller: _controller,
              filterKey: (_type, _status, _q),
              fetch: (page) => repo.list(page: page, type: _type, status: _status, q: _q),
              emptyIcon: Icons.assignment_ind_outlined,
              emptyTitle: 'No site reports',
              emptyMessage: (_type != null || _status != null || _q.isNotEmpty)
                  ? 'Nothing matches these filters.'
                  : null,
              itemBuilder: (context, r) => SiteReportCard(report: r),
            ),
          ),
        ],
      ),
    );
  }
}

/// Icon of each written part of a report.
const siteReportIcons = <String, IconData>{
  'work_done': Icons.construction,
  'successes': Icons.check_circle_outline,
  'challenges': Icons.warning_amber_rounded,
  'next_plan': Icons.event_note_outlined,
};

class SiteReportCard extends StatelessWidget {
  const SiteReportCard({super.key, required this.report});
  final SiteReportSummary report;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final r = report;
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => context.push('/site-reports/${r.id}'),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              IconTile(switch (r.type) {
                'weekly' => Icons.date_range_outlined,
                'monthly' => Icons.calendar_month_outlined,
                _ => Icons.today_outlined,
              }),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    TitleWithBadge(
                      title: Text(
                        r.periodLabel,
                        style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                      ),
                      badge: StatusBadge.status(label: r.statusLabel, statusTone: r.statusTone, dense: true),
                    ),
                    const SizedBox(height: 4),
                    Text('${r.typeLabel} · ${r.project?.label ?? ''}'),
                    Text(
                      [r.reportNo, r.author?.name].whereType<String>().join(' · '),
                      style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
