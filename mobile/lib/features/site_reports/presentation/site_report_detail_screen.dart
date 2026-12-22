import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/util/data_revision.dart';
import '../../../core/widgets/common.dart';
import '../../../core/widgets/graphics.dart';
import '../../../core/widgets/pdf_viewer_screen.dart';
import '../../auth/data/auth_controller.dart';
import '../../operations/presentation/photo_proof.dart';
import '../data/site_reports_repository.dart';
import '../domain/site_report_models.dart';
import 'site_reports_screen.dart';

class SiteReportDetailScreen extends ConsumerStatefulWidget {
  const SiteReportDetailScreen({super.key, required this.id});
  final int id;

  @override
  ConsumerState<SiteReportDetailScreen> createState() => _SiteReportDetailScreenState();
}

class _SiteReportDetailScreenState extends ConsumerState<SiteReportDetailScreen> {
  bool _busy = false;

  SiteReportsRepository get _repo => ref.read(siteReportsRepositoryProvider);
  void _reload() => ref.invalidate(siteReportProvider(widget.id));

  Future<void> _run(Future<void> Function() action, String done) async {
    setState(() => _busy = true);
    try {
      await action();
      if (!mounted) return;
      ref.read(dataRevisionProvider.notifier).bump();
      showSnack(context, done);
    } catch (e) {
      if (!mounted) return;
      if (e is ApiException && e.isConflict) {
        await showConflictDialog(context, e.message);
        ref.read(dataRevisionProvider.notifier).bump();
      } else {
        showSnack(context, ApiException.messageOf(e), error: true);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _return(SiteReport r) async {
    final comment = await askReason(
      context,
      title: 'Return ${r.summary.reportNo}',
      hint: 'What should the site team correct?',
      confirmLabel: 'Return',
    );
    if (comment == null || !mounted) return;
    await _run(() => _repo.review(r.summary.id, accept: false, comment: comment, seenAt: r.updatedAt), 'Returned to the site team');
  }

  Future<void> _accept(SiteReport r) =>
      _run(() => _repo.review(r.summary.id, accept: true, seenAt: r.updatedAt), '${r.summary.reportNo} accepted');

  Future<void> _send(SiteReport r) async {
    final summary = await showDialog<String>(context: context, builder: (_) => const _SummaryDialog());
    if (summary == null || !mounted) return;
    await _run(() => _repo.send(r.summary.id, summary: summary, seenAt: r.updatedAt), 'Sent to the Overall Manager');
  }

  Future<void> _delete(SiteReport r) async {
    final ok = await confirmDialog(
      context,
      title: 'Delete draft ${r.summary.reportNo}?',
      message: 'The draft and its photos are deleted. This cannot be undone.',
      confirmLabel: 'Delete',
      destructive: true,
    );
    if (!ok || !mounted) return;
    setState(() => _busy = true);
    try {
      await _repo.delete(r.summary.id);
      if (!mounted) return;
      showSnack(context, 'Draft deleted');
      final revision = ref.read(dataRevisionProvider.notifier);
      context.canPop() ? context.pop() : context.go('/site-reports');
      revision.bump();
    } catch (e) {
      if (mounted) showSnack(context, ApiException.messageOf(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _pdf(SiteReport r) async {
    setState(() => _busy = true);
    try {
      final file = await _repo.pdf(r.summary.id);
      final name = '${r.summary.reportNo}.pdf';
      final path = '${(await getTemporaryDirectory()).path}${Platform.pathSeparator}$name';
      await File(path).writeAsBytes(file.bytes, flush: true);
      if (!mounted) return;
      await Navigator.of(context).push(
        MaterialPageRoute<void>(builder: (_) => PdfViewerScreen(title: r.summary.reportNo, fileName: name, bytes: file.bytes, path: path)),
      );
    } catch (e) {
      if (mounted) showSnack(context, ApiException.messageOf(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(siteReportProvider(widget.id));
    final r = async.value;
    return Scaffold(
      appBar: AppBar(
        title: Text(r?.summary.reportNo ?? 'Site report'),
        actions: [
          if (r != null)
            IconButton(tooltip: 'View PDF', onPressed: _busy ? null : () => _pdf(r), icon: const Icon(Icons.picture_as_pdf_outlined)),
          if (r?.can.delete ?? false)
            IconButton(tooltip: 'Delete draft', onPressed: _busy ? null : () => _delete(r!), icon: const Icon(Icons.delete_outline)),
          IconButton(tooltip: 'Reload', onPressed: _reload, icon: const Icon(Icons.refresh)),
        ],
        bottom: _busy
            ? const PreferredSize(preferredSize: Size.fromHeight(3), child: LinearProgressIndicator(minHeight: 3))
            : null,
      ),
      body: async.when(
        skipLoadingOnRefresh: true,
        skipLoadingOnReload: true,
        loading: () => const SkeletonList(count: 3),
        error: (e, _) => ErrorView(error: e, onRetry: _reload),
        data: (r) => RefreshIndicator(
          onRefresh: () => ref.refresh(siteReportProvider(widget.id).future),
          child: _Body(report: r, onPhotoAdded: _reload),
        ),
      ),
      bottomNavigationBar: r == null ? null : _actions(r),
    );
  }

  Widget? _actions(SiteReport r) {
    final scheme = Theme.of(context).colorScheme;
    final buttons = <Widget>[
      if (r.can.review)
        OutlinedButton(
          key: const Key('site-report-return'),
          style: OutlinedButton.styleFrom(foregroundColor: scheme.error, side: BorderSide(color: scheme.error)),
          onPressed: _busy ? null : () => _return(r),
          child: const Text('Return'),
        ),
      if (r.can.review)
        OutlinedButton(key: const Key('site-report-accept'), onPressed: _busy ? null : () => _accept(r), child: const Text('Accept')),
      if (r.can.send)
        FilledButton.icon(
          key: const Key('site-report-send'),
          onPressed: _busy ? null : () => _send(r),
          icon: const Icon(Icons.send),
          label: const Text('Send to Overall Manager'),
        ),
      if (r.can.edit)
        FilledButton.icon(
          key: const Key('site-report-edit'),
          onPressed: _busy ? null : () => context.push('/site-reports/${r.summary.id}/edit'),
          icon: const Icon(Icons.edit_outlined),
          label: Text(r.summary.status == 'returned' ? 'Correct and resubmit' : 'Continue and submit'),
        ),
    ];
    if (buttons.isEmpty) return null;
    return Material(
      elevation: 8,
      color: scheme.surface,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: ResponsiveCenter(child: Wrap(spacing: 10, runSpacing: 8, alignment: WrapAlignment.end, children: buttons)),
        ),
      ),
    );
  }
}

class _Body extends ConsumerWidget {
  const _Body({required this.report, required this.onPhotoAdded});
  final SiteReport report;
  final VoidCallback onPhotoAdded;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final f = ref.watch(formattersProvider);
    final theme = Theme.of(context);
    final r = report;
    final s = r.summary;
    final children = <Widget>[
      Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TitleWithBadge(
                title: Text(s.periodLabel, style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                badge: StatusBadge.status(label: s.statusLabel, statusTone: s.statusTone),
              ),
              const SizedBox(height: 18),
              StepLine(steps: _steps(s.status)),
              const Divider(height: 28),
              InfoField(label: '${s.typeLabel} report', value: s.project?.label ?? '', icon: Icons.apartment_outlined),
              const SizedBox(height: 12),
              InfoField(
                label: r.submittedBy == null ? 'Started by' : 'Submitted by',
                value: [r.submittedBy?.name ?? s.author?.name, if (r.submittedAt != null) f.dateTime(r.submittedAt)].whereType<String>().join(', '),
                icon: Icons.person_outline,
              ),
              if (r.workers != null) ...[
                const SizedBox(height: 12),
                InfoField(label: 'Workers on site', value: '${r.workers}', icon: Icons.groups_outlined),
              ],
              if ((r.weather ?? '').isNotEmpty) ...[
                const SizedBox(height: 12),
                InfoField(label: 'Weather', value: r.weather!, icon: Icons.cloud_outlined),
              ],
            ],
          ),
        ),
      ),
      if ((r.reviewComment ?? '').isNotEmpty) _Text('Comment from ${r.reviewedBy?.name ?? 'the project manager'}', r.reviewComment!),
      if ((r.managerSummary ?? '').isNotEmpty) _Text("Project manager's summary", r.managerSummary!),
      for (final e in siteReportSections.entries)
        if (r.texts[e.key]!.isNotEmpty) _Text(e.value, r.texts[e.key]!, icon: siteReportIcons[e.key]),
      const SectionTitle('Materials used and balance', icon: Icons.inventory_2_outlined),
      if (r.materials.isNotEmpty) const MaterialBarLegend(),
      if (r.materials.isEmpty) const Padding(padding: EdgeInsets.all(4), child: Text('No materials on site in this period.')),
      for (final m in r.materials) Padding(padding: const EdgeInsets.only(bottom: 10), child: _MaterialCard(material: m)),
      if (!s.isDaily) ...[
        SectionTitle('Daily reports (${r.dailyReports.length})', icon: Icons.event_available_outlined),
        if (r.dailyReports.isEmpty) const Padding(padding: EdgeInsets.all(4), child: Text('None was submitted in this period.')),
        for (final d in r.dailyReports) Padding(padding: const EdgeInsets.only(bottom: 10), child: SiteReportCard(report: d)),
      ],
      PhotoProofSection(proof: r.proof, docPath: '/site-reports/${s.id}', onChanged: onPhotoAdded),
    ];
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      children: [for (final c in children) ResponsiveCenter(child: SizedBox(width: double.infinity, child: c))],
    );
  }
}

/// The way of a report from draft to the Overall Manager.
List<(String, StepStatus)> _steps(String status) {
  final returned = status == 'returned';
  final reached = switch (status) {
    'submitted' || 'returned' => 1,
    'accepted' => 2,
    'sent' => 3,
    _ => 0,
  };
  return [
    for (final (i, label) in ['Draft', returned ? 'Returned' : 'Submitted', 'Accepted', 'Sent on'].indexed)
      (label, i < reached ? StepStatus.done : (i > reached ? StepStatus.next : (returned ? StepStatus.back : StepStatus.current))),
  ];
}

class _Text extends StatelessWidget {
  const _Text(this.title, this.text, {this.icon});
  final String title;
  final IconData? icon;
  final String text;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      SectionTitle(title, icon: icon),
      Card(child: Padding(padding: const EdgeInsets.all(16), child: Text(text))),
    ],
  );
}

class _MaterialCard extends ConsumerWidget {
  const _MaterialCard({required this.material});
  final SiteMaterial material;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final f = ref.watch(formattersProvider);
    final theme = Theme.of(context);
    final m = material;
    final unit = m.item.unit;
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(m.item.name, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 8),
            MaterialBar(available: m.available.toDouble(), used: double.tryParse(m.used) ?? 0, left: double.tryParse(m.balance)),
            const SizedBox(height: 8),
            Text('Used ${f.qty(m.used)} · Balance ${f.qty(m.balance)} $unit', style: theme.textTheme.bodyLarge),
            Text('Before ${f.qty(m.opening)} · received ${f.qty(m.received)} · returned ${f.qty(m.returned)}', style: muted),
            if (m.counted != null) Text('Counted ${f.qty(m.counted)}', style: muted),
            if (m.hasDifference)
              Text('Difference ${f.qty(m.difference)} $unit', style: TextStyle(color: theme.colorScheme.error, fontWeight: FontWeight.w600)),
            if ((m.note ?? '').isNotEmpty) Text('Note: ${m.note}'),
          ],
        ),
      ),
    );
  }
}

class _SummaryDialog extends StatefulWidget {
  const _SummaryDialog();

  @override
  State<_SummaryDialog> createState() => _SummaryDialogState();
}

class _SummaryDialogState extends State<_SummaryDialog> {
  final _text = TextEditingController();

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Send to the Overall Manager'),
    content: TextField(
      key: const Key('site-report-summary'),
      controller: _text,
      minLines: 3,
      maxLines: 6,
      maxLength: 5000,
      textCapitalization: TextCapitalization.sentences,
      decoration: const InputDecoration(labelText: 'Your summary (optional)', alignLabelWithHint: true),
    ),
    actions: [
      TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
      FilledButton(onPressed: () => Navigator.pop(context, _text.text.trim()), child: const Text('Send')),
    ],
  );
}
