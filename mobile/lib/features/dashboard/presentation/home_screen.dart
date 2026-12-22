import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/config/branding.dart';
import '../../../core/format/formatters.dart';
import '../../../core/layout/responsive.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/util/data_revision.dart';
import '../../../core/util/website.dart';
import '../../../core/widgets/charts.dart';
import '../../../core/widgets/collapsible.dart';
import '../../../core/widgets/common.dart';
import '../../auth/data/auth_controller.dart';
import '../../reports/data/reports_repository.dart';
import '../../requests/domain/request_models.dart';
import '../../requests/presentation/request_card.dart';
import '../../stock/data/stock_repository.dart';
import '../../stock/presentation/item_widgets.dart';
import '../data/dashboard_repository.dart';
import '../domain/dashboard_models.dart';

class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider);
    final dashboard = ref.watch(dashboardProvider);
    final unread = ref.watch(unreadCountProvider);

    Future<void> refresh() async {
      ref.read(dataRevisionProvider.notifier).bump();
      try {
        await ref.read(dashboardProvider.future);
      } catch (_) {}
    }

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Hello, ${user?.name.split(' ').first ?? ''}'),
            Text(
              ref.watch(appNameProvider),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: Theme.of(context).appBarTheme.foregroundColor?.withValues(alpha: 0.8),
              ),
            ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: unread > 0 ? 'Notifications, $unread unread' : 'Notifications',
            onPressed: () => context.push('/notifications'),
            icon: Badge(
              isLabelVisible: unread > 0,
              label: Text(unread > 99 ? '99+' : '$unread'),
              child: const Icon(Icons.notifications_outlined),
            ),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: refresh,
        child: dashboard.when(
          skipLoadingOnRefresh: true,
          skipLoadingOnReload: true,
          loading: () => const _DashboardSkeleton(),
          error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(dashboardProvider)),
          data: (d) => _DashboardBody(dashboard: d),
        ),
      ),
    );
  }
}

/// Order of the page: what needs this person now, the shortcuts, then figures to read.
class _DashboardBody extends ConsumerWidget {
  const _DashboardBody({required this.dashboard});
  final Dashboard dashboard;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final f = ref.watch(formattersProvider);
    final theme = Theme.of(context);
    final canApprove = ref.watch(currentUserProvider)?.can.approveRequests ?? false;
    final side = pagePadding(context);
    // Phones: one column. Tablets: the work on the left, stock and charts on the right.
    final work = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: 16),
        ResponsiveCenter(child: _TodoCard(cards: dashboard.todo, formatters: f)),
        if (dashboard.figures.isNotEmpty) ...[
          const ResponsiveCenter(child: SectionTitle('At a glance')),
          ResponsiveCenter(child: _FiguresCard(cards: dashboard.figures, formatters: f)),
        ],
        if (canApprove && dashboard.awaitingMe.isNotEmpty) _AwaitingSection(requests: dashboard.awaitingMe),
      ],
    );
    const stock = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [_OutOfStockSection(), _OverviewSection()],
    );
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.only(bottom: 32),
      children: [
        BrandHeader(
          maxWidth: ContentWidth.wide,
          padding: EdgeInsets.fromLTRB(side, 4, side, 18),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                DateFormat('EEEE, d MMMM').format(DateTime.now()),
                style: theme.textTheme.labelLarge?.copyWith(
                  color: BrandHeader.foreground(context).withValues(alpha: 0.85),
                ),
              ),
              const SizedBox(height: 12),
              const _QuickActions(),
            ],
          ),
        ),
        Padding(
          padding: EdgeInsets.symmetric(horizontal: side),
          child: ResponsiveCenter(
            maxWidth: ContentWidth.wide,
            child: TwoPane(breakpoint: 880, startFlex: 1, endFlex: 1, gap: 24, start: work, end: stock),
          ),
        ),
      ],
    );
  }
}

/// Opens the list behind a dashboard card, or null when there is none.
VoidCallback? _cardAction(BuildContext context, WidgetRef ref, DashboardCard card) {
  if (card.opensWebsite) {
    return () => openWebsite(
      context,
      ref,
      path: '/counts?status=submitted',
      title: 'Approve stock counts',
      message: 'Stock counts are checked and approved on the website.',
    );
  }
  final route = switch (card.key) {
    'awaiting_me' => '/approvals',
    'my_open_requests' => '/requests',
    'low_stock' || 'out_of_stock' => '/stock',
    'claims_awaiting' || 'claims_unpaid' => '/claims',
    'issued_vouchers_month' || 'issued_items_month' || 'issues_unacknowledged' || 'ready_to_issue' => '/issues',
    'prs_to_approve' => '/purchasing?status=submitted',
    'pos_to_approve' => '/purchasing?tab=orders&status=pending_approval',
    'pos_to_receive' => '/purchasing?tab=orders&status=receivable',
    'site_reports_to_review' => '/site-reports?status=submitted',
    'transfers_to_receive' => '/transfers?status=in_transit',
    _ => null,
  };
  if (route == null) return null;
  return () {
    if (route == '/stock') {
      ref.read(stockFilterProvider.notifier).set(card.key == 'low_stock' ? StockFilter.low : StockFilter.out);
    }
    // The bottom-bar screens are switched to; the others open on top of Home.
    const tabs = {'/approvals', '/requests', '/stock'};
    tabs.contains(route) ? context.go(route) : context.push(route);
  };
}

IconData _cardIcon(String key) => switch (key) {
  'awaiting_me' => Icons.fact_check_outlined,
  'ready_to_issue' => Icons.outbox_outlined,
  'my_open_requests' => Icons.assignment_outlined,
  'low_stock' => Icons.warning_amber_rounded,
  'out_of_stock' => Icons.remove_shopping_cart_outlined,
  'issued_vouchers_month' => Icons.receipt_outlined,
  'issued_items_month' => Icons.inventory_2_outlined,
  'issues_unacknowledged' => Icons.draw_outlined,
  'prs_to_approve' => Icons.request_quote_outlined,
  'pos_to_approve' => Icons.shopping_cart_outlined,
  'counts_to_approve' => Icons.checklist_outlined,
  'transfers_to_receive' => Icons.local_shipping_outlined,
  'pos_to_receive' => Icons.move_to_inbox_outlined,
  'claims_awaiting' => Icons.receipt_long_outlined,
  'site_reports_to_review' => Icons.assignment_ind_outlined,
  'claims_unpaid' => Icons.payments_outlined,
  _ => Icons.insights_outlined,
};

String _cardValue(DashboardCard card, Formatters f) => switch (card.value) {
  final num v => f.count(v),
  final String v => f.decimal(v, maxDecimals: 2),
  _ => Formatters.dash,
};

/// Shortcuts on the brand band: the main one filled, the others outlined.
class _QuickActions extends ConsumerWidget {
  const _QuickActions();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final can = ref.watch(currentUserProvider)?.can;
    final scheme = Theme.of(context).colorScheme;
    final onBand = BrandHeader.foreground(context);
    final actions = <(IconData, String, VoidCallback)>[
      if (can?.createRequest ?? false) (Icons.add, 'New request', () => context.push('/request/new')),
      if (can?.submitClaim ?? false) (Icons.receipt_long_outlined, 'New claim', () => context.push('/claims/new')),
      if (can?.createSiteReport ?? false) (Icons.assignment_ind_outlined, 'Site report', () => context.push('/site-reports/new')),
      (Icons.search, 'Check stock', () => context.go('/stock')),
      (Icons.insights_outlined, 'Reports', () => context.push('/reports')),
    ];
    const size = Size(0, 44);
    const padding = EdgeInsets.symmetric(horizontal: 14);
    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: [
        for (final (i, (icon, label, onPressed)) in actions.indexed)
          i == 0
              ? FilledButton.icon(
                  style: FilledButton.styleFrom(
                    backgroundColor: scheme.tertiary,
                    foregroundColor: scheme.onTertiary,
                    minimumSize: size,
                    padding: padding,
                  ),
                  onPressed: onPressed,
                  icon: Icon(icon, size: 20),
                  label: Text(label),
                )
              : OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: onBand,
                    side: BorderSide(color: onBand.withValues(alpha: 0.45)),
                    minimumSize: size,
                    padding: padding,
                  ),
                  onPressed: onPressed,
                  icon: Icon(icon, size: 18),
                  label: Text(label),
                ),
      ],
    );
  }
}

/// "Waiting for you": one row per kind of work, or a clear "all caught up".
class _TodoCard extends ConsumerWidget {
  const _TodoCard({required this.cards, required this.formatters});
  final List<DashboardCard> cards;
  final Formatters formatters;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    if (cards.isEmpty) {
      return Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: [
              const IconTile(Icons.task_alt, tone: Tone.approved),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('You are all caught up', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 2),
                    Text(
                      'Nothing needs your action right now.',
                      style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      );
    }
    return Card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 6),
            child: Semantics(
              header: true,
              child: Text('Waiting for you', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
            ),
          ),
          for (final (i, card) in cards.indexed) ...[
            if (i > 0) const Divider(height: 1, indent: 68),
            ListTile(
              key: Key('todo-${card.key}'),
              leading: IconTile(_cardIcon(card.key), tone: Tone.gold),
              title: Text(card.label, style: const TextStyle(fontWeight: FontWeight.w600)),
              trailing: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  CountPill(_cardValue(card, formatters)),
                  const SizedBox(width: 4),
                  Icon(card.opensWebsite ? Icons.open_in_new : Icons.chevron_right, color: theme.colorScheme.onSurfaceVariant),
                ],
              ),
              onTap: _cardAction(context, ref, card),
            ),
          ],
          const SizedBox(height: 4),
        ],
      ),
    );
  }
}

/// All figures in one card, divided by hairlines: 2 across on phones, 4 on tablets. Zeros are grey.
class _FiguresCard extends StatelessWidget {
  const _FiguresCard({required this.cards, required this.formatters});
  final List<DashboardCard> cards;
  final Formatters formatters;

  @override
  Widget build(BuildContext context) => Card(
    child: LayoutBuilder(
      builder: (context, c) {
        // One across when the phone's text size leaves no room for two.
        final room = c.maxWidth / MediaQuery.textScalerOf(context).scale(1);
        final columns = room >= 600 ? 4 : (room >= 240 ? 2 : 1);
        return Column(
          children: [
            for (var start = 0; start < cards.length; start += columns) ...[
              if (start > 0) const Divider(height: 1),
              IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (var i = start; i < start + columns && i < cards.length; i++) ...[
                      if (i > start) const VerticalDivider(width: 1),
                      Expanded(
                        child: _Figure(card: cards[i], formatters: formatters),
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ],
        );
      },
    ),
  );
}

class _Figure extends ConsumerWidget {
  const _Figure({required this.card, required this.formatters});
  final DashboardCard card;
  final Formatters formatters;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tone = card.isZero ? Tone.muted : toneFromCard(card.tone);
    final value = _cardValue(card, formatters);
    final onTap = _cardAction(context, ref, card);
    return Semantics(
      button: onTap != null,
      label: '${card.label}: $value',
      onTap: onTap,
      excludeSemantics: true,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              IconTile(_cardIcon(card.key), tone: tone, size: 32),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: Alignment.centerLeft,
                      child: Text(
                        value,
                        maxLines: 1,
                        style: theme.textTheme.titleLarge?.copyWith(
                          fontWeight: FontWeight.w800,
                          height: 1.15,
                          color: card.isZero
                              ? scheme.onSurfaceVariant
                              : tone == Tone.rejected
                              ? ToneColors.of(tone, theme.brightness).foreground
                              : scheme.onSurface,
                        ),
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      card.label,
                      style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant, height: 1.25),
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

/// The oldest requests waiting for this person, ready to open.
class _AwaitingSection extends StatelessWidget {
  const _AwaitingSection({required this.requests});
  final List<RequestSummary> requests;

  @override
  Widget build(BuildContext context) => ResponsiveCenter(
    child: CollapsibleSection(
      title: 'Requests to decide',
      storageKey: 'home-awaiting',
      trailing: TextButton(onPressed: () => context.go('/approvals'), child: const Text('See all')),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, r) in requests.indexed) ...[if (i > 0) const SizedBox(height: 8), RequestCard(request: r)],
        ],
      ),
    ),
  );
}

/// Items with nothing on hand: the first five, with a link to the full list in Stock.
/// Uses `GET /items?out=1`, so it also works on servers without the dashboard card.
class _OutOfStockSection extends ConsumerWidget {
  const _OutOfStockSection();

  static const _preview = 5;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final f = ref.watch(formattersProvider);
    final async = ref.watch(outOfStockPreviewProvider);
    final page = async.value;
    // Quietly hidden while first loading or if it fails; the dashboard has its own error view.
    if (page == null) return const SizedBox.shrink();
    final items = page.data;
    final total = page.meta.total > items.length ? page.meta.total : items.length;

    void seeAll() {
      ref.read(stockFilterProvider.notifier).set(StockFilter.out);
      context.go('/stock');
    }

    return ResponsiveCenter(
      child: CollapsibleSection(
        title: 'Out of stock',
        storageKey: 'home-out-of-stock',
        trailing: items.isEmpty
            ? null
            : Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  CountPill('$total', tone: Tone.rejected),
                  TextButton(onPressed: seeAll, child: const Text('See all')),
                ],
              ),
        child: Card(
            child: items.isEmpty
                ? const ListTile(
                    leading: Icon(Icons.check_circle_outline, color: ChartColors.good),
                    title: Text('Nothing is out of stock'),
                    subtitle: Text('Every active item has stock in at least one store.'),
                  )
                : Column(
                    children: [
                      for (var i = 0; i < items.length && i < _preview; i++) ...[
                        if (i > 0) const Divider(height: 1, indent: 64),
                        ItemTile(item: items[i], formatters: f, dense: true),
                      ],
                      if (total > _preview) ...[
                        const Divider(height: 1),
                        ListTile(
                          dense: true,
                          title: Text(
                            'View all $total out-of-stock items',
                            style: TextStyle(color: Theme.of(context).colorScheme.primary, fontWeight: FontWeight.w600),
                          ),
                          trailing: Icon(Icons.arrow_forward, color: Theme.of(context).colorScheme.primary, size: 18),
                          onTap: seeAll,
                        ),
                      ],
                    ],
                  ),
        ),
      ),
    );
  }
}

/// Stock status and requests by status from `GET /reports` (last 30 days), folded to a row of
/// figures until opened, linking to the Reports screen.
/// Hidden on servers without the reports endpoint.
class _OverviewSection extends ConsumerWidget {
  const _OverviewSection();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final f = ref.watch(formattersProvider);
    final summary = ref.watch(reportSummaryProvider(30)).value;
    if (summary == null) return const SizedBox.shrink();
    final charts = [
      ?summary.chart('stock_status'),
      ?summary.chart('requests_by_status'),
    ].where((c) => !c.isEmpty).toList();
    if (charts.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ResponsiveCenter(
          child: SectionTitle(
            'Overview',
            trailing: TextButton(onPressed: () => context.push('/reports'), child: const Text('All reports')),
          ),
        ),
        for (var i = 0; i < charts.length; i++) ...[
          if (i > 0) const SizedBox(height: 8),
          ResponsiveCenter(
            child: ChartCard(
              chart: charts[i],
              formatters: f,
              maxBars: 5,
              collapsible: true,
              initiallyExpanded: false,
              storageKey: 'home-chart-${charts[i].key}',
            ),
          ),
        ],
      ],
    );
  }
}

class _DashboardSkeleton extends StatelessWidget {
  const _DashboardSkeleton();

  @override
  Widget build(BuildContext context) => ListView(
    physics: const AlwaysScrollableScrollPhysics(),
    padding: const EdgeInsets.all(16),
    children: [
      const Card(child: Padding(padding: EdgeInsets.all(16), child: _CardSkel())),
      const SizedBox(height: 10),
      const Card(child: SizedBox(height: 150, child: Padding(padding: EdgeInsets.all(16), child: _CardSkel()))),
      const SizedBox(height: 24),
      const Skeleton(width: 140, height: 16),
      const SizedBox(height: 12),
      for (var i = 0; i < 3; i++) ...[
        const Card(
          child: Padding(padding: EdgeInsets.all(16), child: _CardSkel()),
        ),
        const SizedBox(height: 10),
      ],
    ],
  );
}

class _CardSkel extends StatelessWidget {
  const _CardSkel();

  @override
  Widget build(BuildContext context) => const Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [Skeleton(width: 36, height: 20), SizedBox(height: 8), Skeleton(width: 70, height: 10)],
  );
}
