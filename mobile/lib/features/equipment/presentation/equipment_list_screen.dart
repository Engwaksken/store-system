import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/util/data_revision.dart';
import '../../../core/widgets/common.dart';
import '../../../core/widgets/paged_list_view.dart';
import '../../auth/data/auth_controller.dart';
import '../../stock/presentation/barcode_scanner.dart';
import '../data/equipment_repository.dart';
import '../domain/equipment_models.dart';

/// Tools & equipment: where each one is, who has it, when it is due back. Scan a label to open it.
class EquipmentListScreen extends ConsumerStatefulWidget {
  const EquipmentListScreen({super.key});

  @override
  ConsumerState<EquipmentListScreen> createState() => _EquipmentListScreenState();
}

class _EquipmentListScreenState extends ConsumerState<EquipmentListScreen> {
  final _controller = PagedListController();
  String? _status;
  String _q = '';

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _scan() async {
    final code = await ref.read(barcodeScannerProvider)(context);
    if (code == null || code.trim().isEmpty || !mounted) return;
    try {
      final eq = await ref.read(equipmentRepositoryProvider).byCode(code);
      if (!mounted) return;
      if (eq == null) {
        showSnack(context, 'No equipment has the code $code.', error: true);
      } else {
        context.push('/equipment/${eq.id}');
      }
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(dataRevisionProvider, (_, _) => _controller.refresh());
    final repo = ref.watch(equipmentRepositoryProvider);
    final f = ref.watch(formattersProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Tools & equipment')),
      floatingActionButtonLocation: const AbovePagerFabLocation(),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('equipment-scan'),
        onPressed: _scan,
        icon: const Icon(Icons.qr_code_scanner),
        label: const Text('Scan label'),
      ),
      body: Column(
        children: [
          SearchField(hint: 'Asset number or name', onChanged: (v) => setState(() => _q = v)),
          FilterChipsBar<String?>(
            options: equipmentStatusFilters,
            selected: _status,
            onSelected: (s) => setState(() => _status = s),
          ),
          Expanded(
            child: PagedListView<EquipmentItem>(
              controller: _controller,
              filterKey: (_status, _q),
              fetch: (page) => repo.list(page: page, status: _status, q: _q),
              emptyIcon: Icons.handyman_outlined,
              emptyTitle: 'No equipment',
              emptyMessage: (_status != null || _q.isNotEmpty) ? 'Nothing matches these filters.' : 'Tools are registered on the web.',
              itemBuilder: (context, e) {
                final muted = Theme.of(context).colorScheme.onSurfaceVariant;
                final where = [
                  if (e.projectCode != null) e.projectCode!,
                  if (e.holder != null) e.holder!,
                  if (e.dueOn != null) 'due ${f.date(e.dueOn)}',
                ].join(' · ');
                return Card(
                  child: ListTile(
                    onTap: () => context.push('/equipment/${e.id}'),
                    title: Text(e.name),
                    subtitle: Text(
                      '${e.assetNo}${where.isEmpty ? ' · ${e.homeStore ?? ''}' : ' · $where'}',
                      style: TextStyle(color: muted),
                    ),
                    trailing: StatusBadge.status(label: e.overdue ? 'Overdue' : e.statusLabel, statusTone: e.tone, dense: true),
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}
