import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/widgets/common.dart';
import '../../../core/widgets/paged_list_view.dart';
import '../../auth/data/auth_controller.dart';
import '../data/stock_repository.dart';
import '../domain/stock_models.dart';
import 'barcode_scanner.dart';

/// Searchable item picker (GET /items?q=&active=1) in a bottom sheet.
Future<Item?> pickItem(BuildContext context) => showModalBottomSheet<Item>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (_) => const FractionallySizedBox(heightFactor: 0.9, child: _ItemPicker()),
    );

class _ItemPicker extends ConsumerStatefulWidget {
  const _ItemPicker();

  @override
  ConsumerState<_ItemPicker> createState() => _ItemPickerState();
}

class _ItemPickerState extends ConsumerState<_ItemPicker> {
  String _q = '';

  /// null = all, true = available in store, false = out of stock.
  bool? _available;
  bool _scanning = false;

  /// Camera scan: the matching item is chosen at once.
  Future<void> _scan() async {
    final code = await ref.read(barcodeScannerProvider)(context);
    if (code == null || !mounted) return;
    setState(() => _scanning = true);
    try {
      final item = await ref.read(stockRepositoryProvider).itemByCode(code);
      if (!mounted) return;
      if (item == null) {
        showSnack(context, 'No item has the code $code.', error: true);
      } else if (!item.isActive) {
        showSnack(context, '${item.name} is inactive and cannot be chosen.', error: true);
      } else {
        Navigator.pop(context, item);
      }
    } catch (e) {
      if (mounted) showSnack(context, 'Could not look the code up. Check the connection.', error: true);
    } finally {
      if (mounted) setState(() => _scanning = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final repo = ref.watch(stockRepositoryProvider);
    final f = ref.watch(formattersProvider);
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(
            children: [
              Expanded(child: Text('Choose an item', style: Theme.of(context).textTheme.titleMedium)),
              IconButton(
                key: const Key('item-picker-scan'),
                tooltip: 'Scan a barcode',
                onPressed: _scanning ? null : _scan,
                icon: _scanning
                    ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.qr_code_scanner),
              ),
              IconButton(
                tooltip: 'Close',
                onPressed: () => Navigator.pop(context),
                icon: const Icon(Icons.close),
              ),
            ],
          ),
        ),
        SearchField(hint: 'Search SKU or name', onChanged: (v) => setState(() => _q = v)),
        FilterChipsBar<bool?>(
          options: const [(null, 'All'), (true, 'Available in store'), (false, 'Out of stock')],
          selected: _available,
          onSelected: (v) => setState(() => _available = v),
        ),
        Expanded(
          child: PagedListView<Item>(
            filterKey: (_q, _available),
            padding: const EdgeInsets.fromLTRB(8, 4, 8, 24),
            separator: 0,
            fetch: (page) => repo.items(page: page, q: _q, activeOnly: true, inStock: _available == true, outOfStock: _available == false),
            emptyTitle: 'No items found',
            emptyIcon: Icons.search_off,
            itemBuilder: (context, item) => ListTile(
              title: Text(item.name),
              subtitle: Text(item.outOfStock ? '${item.sku} · out of stock (will need restocking)' : '${item.sku} · ${f.qty(item.onHand)} ${item.unit} on hand'),
              trailing: item.low ? const Icon(Icons.warning_amber, color: Colors.orange, semanticLabel: 'Low stock') : null,
              onTap: () => Navigator.pop(context, item),
            ),
          ),
        ),
      ],
    );
  }
}
