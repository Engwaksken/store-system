import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/offline/outbox.dart';
import '../../core/offline/response_cache.dart';
import '../../core/widgets/common.dart';

/// Strip under the app bar while the phone has no signal or documents are waiting to be sent.
class OfflineBanner extends ConsumerWidget {
  const OfflineBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final offline = ref.watch(offlineProvider);
    final box = ref.watch(outboxProvider);
    if (!offline && box.isEmpty) return const SizedBox.shrink();
    final scheme = Theme.of(context).colorScheme;
    final parts = <String>[
      if (offline) 'No connection: showing saved data',
      if (box.waiting > 0) '${box.waiting} waiting to send',
      if (box.problems > 0) '${box.problems} need${box.problems == 1 ? 's' : ''} your attention',
    ];
    final warn = box.problems > 0;
    return Material(
      color: warn ? scheme.errorContainer : scheme.secondaryContainer,
      child: SafeArea(
        bottom: false,
        child: InkWell(
          onTap: box.isEmpty ? null : () => context.push('/outbox'),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 6, 8, 6),
            child: Row(
              children: [
                Icon(offline ? Icons.cloud_off : Icons.outbox_outlined, size: 18, color: warn ? scheme.onErrorContainer : scheme.onSecondaryContainer),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(parts.join(' · '), style: TextStyle(color: warn ? scheme.onErrorContainer : scheme.onSecondaryContainer)),
                ),
                if (box.sending)
                  const Padding(
                    padding: EdgeInsets.all(8),
                    child: SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2)),
                  )
                else if (box.waiting > 0)
                  TextButton(onPressed: () => ref.read(outboxProvider.notifier).flush(), child: const Text('Send now')),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Documents saved on this phone while there was no signal.
class OutboxScreen extends ConsumerWidget {
  const OutboxScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final box = ref.watch(outboxProvider);
    final outbox = ref.read(outboxProvider.notifier);
    ref.listen(outboxProvider.select((s) => (s.sending, s.lastSent)), (prev, next) {
      if (prev != null && prev.$1 && !next.$1 && next.$2 > 0) showSnack(context, '${next.$2} document(s) sent.');
    });
    return Scaffold(
      appBar: AppBar(title: const Text('Waiting to send')),
      body: box.isEmpty
          ? const EmptyView(icon: Icons.cloud_done_outlined, title: 'Nothing waiting', message: 'Everything recorded on this phone has reached the server.')
          : ListView(
              padding: const EdgeInsets.all(12),
              children: [
                const Padding(
                  padding: EdgeInsets.fromLTRB(4, 0, 4, 12),
                  child: Text(
                    'These were recorded without signal. They are sent automatically when the connection is back, '
                    'in the order they were made, and never recorded twice. Stock and voucher numbers update once sent.',
                  ),
                ),
                for (final e in box.entries)
                  Card(
                    child: ListTile(
                      leading: Icon(
                        e.needsAttention ? Icons.error_outline : Icons.schedule,
                        color: e.needsAttention ? Theme.of(context).colorScheme.error : null,
                      ),
                      title: Text(e.title),
                      subtitle: Text(
                        [
                          'Saved ${_when(e.savedAt)}',
                          if (e.photoCount > 0) e.photoCount == 1 ? 'with photo' : 'with ${e.photoCount} photos',
                          if (e.needsAttention) 'Refused: ${e.problem}' else if (e.attempts > 0) 'Tried ${e.attempts} time(s)',
                        ].join(' · '),
                      ),
                      isThreeLine: e.needsAttention,
                      trailing: PopupMenuButton<String>(
                        onSelected: (v) async {
                          if (v == 'retry') await outbox.retry(e.key);
                          if (v == 'discard' && context.mounted) {
                            final ok = await confirmDialog(
                              context,
                              title: 'Discard ${e.title}?',
                              message: 'It is deleted from this phone and never sent. Record it again if it really happened.',
                              confirmLabel: 'Discard',
                              destructive: true,
                            );
                            if (ok) await outbox.discard(e.key);
                          }
                        },
                        itemBuilder: (_) => const [
                          PopupMenuItem(value: 'retry', child: Text('Send again')),
                          PopupMenuItem(value: 'discard', child: Text('Discard')),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
      floatingActionButton: box.waiting > 0
          ? FloatingActionButton.extended(
              onPressed: box.sending ? null : () => outbox.flush(),
              icon: const Icon(Icons.send),
              label: Text(box.sending ? 'Sending...' : 'Send now'),
            )
          : null,
    );
  }

  static String _when(DateTime t) {
    String two(int n) => n.toString().padLeft(2, '0');
    final now = DateTime.now();
    final time = '${two(t.hour)}:${two(t.minute)}';
    return t.year == now.year && t.month == now.month && t.day == now.day ? 'today at $time' : '${t.year}-${two(t.month)}-${two(t.day)} $time';
  }
}
