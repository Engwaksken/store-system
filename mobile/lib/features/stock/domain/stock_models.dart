import 'package:decimal/decimal.dart';

import '../../../core/api/json.dart';
import '../../../core/api/refs.dart';

/// A unit an item can be entered in. The first of [Item.units] is the base (stock) unit, factor 1.
class ItemUnit {
  const ItemUnit({required this.id, required this.abbr, required this.factor});
  final int id;
  final String abbr;

  /// Base units in one of this unit, as sent by the server (e.g. "600").
  final String factor;

  factory ItemUnit.fromJson(Json json) => ItemUnit(
        id: asInt(json['id']),
        abbr: asString(json['abbr']),
        factor: asDecimalString(json['factor']) ?? '1',
      );
}

class Item {
  const Item({
    required this.id,
    required this.sku,
    required this.name,
    this.category,
    required this.unit,
    this.onHand,
    this.minLevel,
    required this.low,
    this.outOfStock = false,
    required this.isActive,
    this.avgCost,
    this.units = const [],
  });

  final int id;
  final String sku;
  final String name;
  final String? category;
  final String unit;
  final String? onHand;
  final String? minLevel;
  final bool low;

  /// Active item with nothing on hand (in the selected store, else in all stores).
  final bool outOfStock;
  final bool isActive;

  /// Only present when the user may view stock value.
  final String? avgCost;

  /// Units a quantity may be entered in, base unit first. Empty from servers without unit conversions.
  final List<ItemUnit> units;

  /// Active item with nothing on hand. Older servers do not send `out_of_stock`, so it is
  /// worked out from `on_hand` (no number counts as nothing on hand).
  static bool _outOfStock(Json json) {
    if (json.containsKey('out_of_stock')) return asBool(json['out_of_stock']);
    if (!asBool(json['is_active'], true)) return false;
    final onHand = Decimal.tryParse(asDecimalString(json['on_hand']) ?? '');
    return onHand == null || onHand <= Decimal.zero;
  }

  factory Item.fromJson(Json json) => Item(
        id: asInt(json['id']),
        sku: asString(json['sku']),
        name: asString(json['name']),
        category: asStringOrNull(json['category']),
        unit: asString(json['unit']),
        onHand: asDecimalString(json['on_hand']),
        minLevel: asDecimalString(json['min_level']),
        low: asBool(json['low']),
        outOfStock: _outOfStock(json),
        isActive: asBool(json['is_active'], true),
        avgCost: asDecimalString(json['avg_cost']),
        units: [
          for (final u in (json['units'] is List ? json['units'] as List : const []))
            if (u is Map) ItemUnit.fromJson(u.cast<String, dynamic>()),
        ],
      );
}

class StoreBalance {
  const StoreBalance({required this.store, this.onHand});
  final CodedRef store;
  final String? onHand;

  factory StoreBalance.fromJson(Json json) => StoreBalance(
        store: CodedRef.fromJson(asMap(json['store'])),
        onHand: asDecimalString(json['on_hand']),
      );
}

class ItemDetail {
  const ItemDetail({required this.item, required this.balances});
  final Item item;
  final List<StoreBalance> balances;

  factory ItemDetail.fromJson(Json json) => ItemDetail(
        item: Item.fromJson(json),
        balances: asList(json['balances'], StoreBalance.fromJson),
      );
}
