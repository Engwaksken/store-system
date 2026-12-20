import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/format/formatters.dart';
import '../../../core/util/data_revision.dart';
import '../../../core/widgets/common.dart';
import '../../auth/data/auth_controller.dart';
import '../data/equipment_repository.dart';
import '../domain/equipment_models.dart';

const _conditionLabels = {'good': 'Good', 'fair': 'Fair', 'poor': 'Poor', 'damaged': 'Damaged'};

class EquipmentDetailScreen extends ConsumerWidget {
  const EquipmentDetailScreen({super.key, required this.id});
  final int id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(equipmentDetailProvider(id));
    void reload() => ref.invalidate(equipmentDetailProvider(id));
    return Scaffold(
      appBar: AppBar(
        title: Text(async.value?.assetNo ?? 'Equipment'),
        actions: [IconButton(tooltip: 'Reload', onPressed: reload, icon: const Icon(Icons.refresh))],
      ),
      body: async.when(
        skipLoadingOnRefresh: true,
        skipLoadingOnReload: true,
        loading: () => const SkeletonList(count: 2),
        error: (e, _) => ErrorView(error: e, onRetry: reload),
        data: (e) => RefreshIndicator(
          onRefresh: () => ref.refresh(equipmentDetailProvider(id).future),
          child: _Body(item: e),
        ),
      ),
    );
  }
}

class _Body extends ConsumerStatefulWidget {
  const _Body({required this.item});
  final EquipmentItem item;

  @override
  ConsumerState<_Body> createState() => _BodyState();
}

class _BodyState extends ConsumerState<_Body> {
  bool _busy = false;

  Future<void> _run(String action, Map<String, dynamic> body, String done) async {
    setState(() => _busy = true);
    try {
      await ref.read(equipmentRepositoryProvider).act(widget.item.id, action, body);
      if (!mounted) return;
      ref.read(dataRevisionProvider.notifier).bump();
      showSnack(context, done);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _checkOut() async {
    final result = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => const _CheckOutSheet(),
    );
    if (result != null) await _run('check-out', result, 'Checked out.');
  }

  Future<void> _withCondition(String action, String title, String done, {bool allowDamaged = true}) async {
    final result = await showDialog<(String, String)>(
      context: context,
      builder: (_) => _ConditionDialog(title: title, allowDamaged: allowDamaged),
    );
    if (result != null) await _run(action, {'condition': result.$1, 'notes': result.$2.isEmpty ? null : result.$2}, done);
  }

  Future<void> _withReason(String action, String title, String hint, String done) async {
    final reason = await askReason(context, title: title, hint: hint);
    if (reason != null) await _run(action, {'notes': reason}, done);
  }

  @override
  Widget build(BuildContext context) {
    final e = widget.item;
    final f = ref.watch(formattersProvider);
    final theme = Theme.of(context);
    final muted = theme.colorScheme.onSurfaceVariant;
    final actions = <Widget>[
      if (e.canOperate && !_busy) ...switch (e.status) {
        'available' => [
            FilledButton.icon(key: const Key('eq-check-out'), onPressed: _checkOut, icon: const Icon(Icons.logout), label: const Text('Check out')),
            OutlinedButton(onPressed: () => _withReason('repair', 'Send for repair', 'What needs repairing', 'Sent for repair.'), child: const Text('Send for repair')),
            OutlinedButton(onPressed: () => _withReason('lost', 'Report lost', 'How it was lost', 'Reported lost.'), child: const Text('Report lost')),
          ],
        'checked_out' => [
            FilledButton.icon(
                key: const Key('eq-check-in'),
                onPressed: () => _withCondition('check-in', 'Record return', 'Returned.'),
                icon: const Icon(Icons.login),
                label: const Text('Record return')),
            OutlinedButton(onPressed: () => _withReason('lost', 'Report lost', 'How it was lost', 'Reported lost.'), child: const Text('Report lost')),
          ],
        'maintenance' => [
            FilledButton(
                onPressed: () => _withCondition('repaired', 'Back from repair', 'Marked repaired.', allowDamaged: false),
                child: const Text('Mark repaired')),
          ],
        'lost' => [FilledButton(onPressed: () => _withCondition('found', 'Found again', 'Marked found.'), child: const Text('Mark found'))],
        _ => const <Widget>[],
      },
      if (_busy) const Center(child: CircularProgressIndicator()),
    ];

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      children: [
        ResponsiveCenter(
          child: Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(children: [
                    Expanded(child: Text(e.name, style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700))),
                    StatusBadge.status(label: e.overdue ? '${e.statusLabel} · overdue' : e.statusLabel, statusTone: e.tone),
                  ]),
                  const SizedBox(height: 4),
                  Text([e.assetNo, if (e.serialNo != null) 'serial ${e.serialNo}', if (e.category != null) e.category!].join(' · '),
                      style: theme.textTheme.bodySmall?.copyWith(color: muted)),
                  const Divider(height: 28),
                  InfoField(label: 'Condition', value: _conditionLabels[e.condition] ?? e.condition, icon: Icons.health_and_safety_outlined),
                  const SizedBox(height: 10),
                  InfoField(label: 'Home store', value: e.homeStore ?? '-', icon: Icons.warehouse_outlined),
                  if (e.status == 'checked_out') ...[
                    const SizedBox(height: 10),
                    InfoField(label: 'Project', value: e.projectCode ?? '-', icon: Icons.apartment_outlined),
                    const SizedBox(height: 10),
                    InfoField(label: 'Held by', value: e.holder ?? '-', icon: Icons.person_outline),
                    const SizedBox(height: 10),
                    InfoField(label: 'Due back', value: e.dueOn == null ? '-' : f.date(e.dueOn), icon: Icons.event_outlined),
                  ],
                  if (actions.isNotEmpty) ...[
                    const SizedBox(height: 16),
                    Wrap(spacing: 8, runSpacing: 8, children: actions),
                  ],
                ],
              ),
            ),
          ),
        ),
        const SizedBox(height: 12),
        ResponsiveCenter(child: const SectionTitle('History')),
        for (final h in e.history)
          ResponsiveCenter(
            child: Card(
              child: ListTile(
                title: Text(h.typeLabel),
                subtitle: Text(
                  [
                    if (h.project != null) h.project!,
                    if (h.holder != null) h.holder!,
                    if (h.condition != null) _conditionLabels[h.condition] ?? h.condition!,
                    if (h.notes != null) h.notes!,
                    '${h.by ?? ''} · ${f.dateTime(h.at)}',
                  ].join('\n'),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

class _CheckOutSheet extends ConsumerStatefulWidget {
  const _CheckOutSheet();

  @override
  ConsumerState<_CheckOutSheet> createState() => _CheckOutSheetState();
}

class _CheckOutSheetState extends ConsumerState<_CheckOutSheet> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  int? _project;
  int? _holder;
  DateTime? _due;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final options = ref.watch(equipmentOptionsProvider);
    final f = ref.watch(formattersProvider);
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.viewInsetsOf(context).bottom + 16),
      child: options.when(
        loading: () => const SizedBox(height: 160, child: Center(child: CircularProgressIndicator())),
        error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(equipmentOptionsProvider)),
        data: (o) => Form(
          key: _form,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text('Check out', style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 12),
              DropdownButtonFormField<int>(
                key: const Key('eq-project'),
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Project'),
                items: [for (final p in o.projects.entries) DropdownMenuItem(value: p.key, child: Text(p.value, overflow: TextOverflow.ellipsis))],
                onChanged: (v) => setState(() => _project = v),
                validator: (v) => v == null ? 'Choose the project' : null,
              ),
              const SizedBox(height: 8),
              DropdownButtonFormField<int?>(
                key: const Key('eq-holder'),
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Taken by'),
                items: [
                  const DropdownMenuItem<int?>(value: null, child: Text('Someone without an account')),
                  for (final u in o.users.entries) DropdownMenuItem<int?>(value: u.key, child: Text(u.value)),
                ],
                onChanged: (v) => setState(() => _holder = v),
              ),
              if (_holder == null) ...[
                const SizedBox(height: 8),
                TextFormField(
                  key: const Key('eq-holder-name'),
                  controller: _name,
                  decoration: const InputDecoration(labelText: 'Their name'),
                  validator: (v) => (v ?? '').trim().isEmpty ? 'Type who takes it' : null,
                ),
              ],
              const SizedBox(height: 8),
              OutlinedButton.icon(
                onPressed: () async {
                  final now = DateTime.now();
                  final d = await showDatePicker(context: context, firstDate: now, lastDate: now.add(const Duration(days: 365)), initialDate: _due ?? now.add(const Duration(days: 7)));
                  if (d != null) setState(() => _due = d);
                },
                icon: const Icon(Icons.event_outlined),
                label: Text(_due == null ? 'Due back (optional)' : 'Due back ${f.date(Formatters.ymd(_due!))}'),
              ),
              const SizedBox(height: 12),
              FilledButton(
                key: const Key('eq-check-out-submit'),
                onPressed: () {
                  if (!_form.currentState!.validate()) return;
                  Navigator.pop(context, {
                    'project_id': _project,
                    'holder_id': _holder,
                    'holder_name': _holder == null ? _name.text.trim() : null,
                    'due_on': _due == null ? null : Formatters.ymd(_due!),
                  });
                },
                child: const Text('Check out'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ConditionDialog extends StatefulWidget {
  const _ConditionDialog({required this.title, required this.allowDamaged});
  final String title;
  final bool allowDamaged;

  @override
  State<_ConditionDialog> createState() => _ConditionDialogState();
}

class _ConditionDialogState extends State<_ConditionDialog> {
  final _notes = TextEditingController();
  String _condition = 'good';

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final needsNote = _condition == 'damaged' && _notes.text.trim().isEmpty;
    return AlertDialog(
      title: Text(widget.title),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          DropdownButtonFormField<String>(
            key: const Key('eq-condition'),
            initialValue: _condition,
            decoration: const InputDecoration(labelText: 'Condition'),
            items: [
              for (final c in _conditionLabels.entries)
                if (widget.allowDamaged || c.key != 'damaged') DropdownMenuItem(value: c.key, child: Text(c.value)),
            ],
            onChanged: (v) => setState(() => _condition = v ?? 'good'),
          ),
          const SizedBox(height: 8),
          TextField(
            controller: _notes,
            onChanged: (_) => setState(() {}),
            decoration: InputDecoration(labelText: _condition == 'damaged' ? 'What is damaged' : 'Notes (optional)'),
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Back')),
        FilledButton(
          key: const Key('eq-condition-save'),
          onPressed: needsNote ? null : () => Navigator.pop(context, (_condition, _notes.text.trim())),
          child: const Text('Save'),
        ),
      ],
    );
  }
}
