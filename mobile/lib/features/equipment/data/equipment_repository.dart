import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/json.dart';
import '../../../core/api/paginated.dart';
import '../../../core/api/providers.dart';
import '../../../core/util/data_revision.dart';
import '../domain/equipment_models.dart';

/// Tools & equipment (`/equipment`).
class EquipmentRepository {
  EquipmentRepository(this._api);
  final ApiClient _api;

  Future<Paginated<EquipmentItem>> list({int page = 1, String? status, String? q}) async =>
      Paginated.fromJson(await _api.get('/equipment', query: {'page': page, 'status': status, 'q': q}), EquipmentItem.fromJson);

  /// The equipment with this scanned asset number / barcode, or null.
  Future<EquipmentItem?> byCode(String code) async {
    final page = Paginated.fromJson(await _api.get('/equipment', query: {'code': code.trim()}), EquipmentItem.fromJson);
    return page.data.isEmpty ? null : page.data.first;
  }

  Future<EquipmentItem> detail(int id) async => EquipmentItem.fromJson(asMap((await _api.get('/equipment/$id'))['data']));

  Future<EquipmentOptions> options() async => EquipmentOptions.fromJson(await _api.get('/equipment/options'));

  /// check-out | check-in | repair | repaired | lost | found | retire
  Future<EquipmentItem> act(int id, String action, Map<String, dynamic> body) async =>
      EquipmentItem.fromJson(asMap((await _api.post('/equipment/$id/$action', body: body))['data']));
}

final equipmentRepositoryProvider = Provider<EquipmentRepository>((ref) => EquipmentRepository(ref.watch(apiClientProvider)));

final equipmentDetailProvider = FutureProvider.autoDispose.family<EquipmentItem, int>((ref, id) {
  ref.watch(dataRevisionProvider);
  return ref.watch(equipmentRepositoryProvider).detail(id);
});

final equipmentOptionsProvider = FutureProvider.autoDispose<EquipmentOptions>((ref) => ref.watch(equipmentRepositoryProvider).options());
