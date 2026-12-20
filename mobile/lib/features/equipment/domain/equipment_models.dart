import '../../../core/api/json.dart';

/// A tool or piece of equipment tracked one by one (`/equipment`).
class EquipmentItem {
  const EquipmentItem({
    required this.id,
    required this.assetNo,
    required this.name,
    this.category,
    this.serialNo,
    required this.status,
    required this.statusLabel,
    required this.overdue,
    required this.condition,
    this.homeStore,
    this.projectCode,
    this.holder,
    this.dueOn,
    required this.canOperate,
    this.history = const [],
  });

  final int id;
  final String assetNo;
  final String name;
  final String? category;
  final String? serialNo;

  /// available | checked_out | maintenance | lost | retired
  final String status;
  final String statusLabel;
  final bool overdue;
  final String condition;
  final String? homeStore;
  final String? projectCode;
  final String? holder;
  final String? dueOn;

  /// The signed-in user may check it out / record its return.
  final bool canOperate;
  final List<EquipmentEvent> history;

  /// Tone for the status badge.
  String get tone => switch (status) {
        'available' => 'approved',
        'checked_out' => overdue ? 'rejected' : 'pending',
        'maintenance' => 'pending',
        _ => 'muted',
      };

  factory EquipmentItem.fromJson(Json json) => EquipmentItem(
        id: asInt(json['id']),
        assetNo: asString(json['asset_no']),
        name: asString(json['name']),
        category: asStringOrNull(json['category']),
        serialNo: asStringOrNull(json['serial_no']),
        status: asString(json['status']),
        statusLabel: asString(json['status_label']),
        overdue: asBool(json['overdue']),
        condition: asString(json['condition'], 'good'),
        homeStore: asStringOrNull(asMapOrNull(json['home_store'])?['code']),
        projectCode: asStringOrNull(asMapOrNull(json['project'])?['code']),
        holder: asStringOrNull(json['holder']),
        dueOn: asStringOrNull(json['due_on']),
        canOperate: asBool(json['can_operate']),
        history: [
          for (final h in (json['history'] is List ? json['history'] as List : const []))
            if (h is Map) EquipmentEvent.fromJson(h.cast<String, dynamic>()),
        ],
      );
}

class EquipmentEvent {
  const EquipmentEvent({required this.typeLabel, this.project, this.holder, this.notes, this.by, this.at, this.condition});
  final String typeLabel;
  final String? project;
  final String? holder;
  final String? notes;
  final String? by;
  final String? at;
  final String? condition;

  factory EquipmentEvent.fromJson(Json json) => EquipmentEvent(
        typeLabel: asString(json['type_label']),
        project: asStringOrNull(json['project']),
        holder: asStringOrNull(json['holder']),
        notes: asStringOrNull(json['notes']),
        by: asStringOrNull(json['by']),
        at: asStringOrNull(json['at']),
        condition: asStringOrNull(json['condition']),
      );
}

class EquipmentOptions {
  const EquipmentOptions({this.projects = const {}, this.users = const {}, this.conditions = const {}});

  /// id → "CODE · Name"
  final Map<int, String> projects;
  final Map<int, String> users;

  /// key → label
  final Map<String, String> conditions;

  factory EquipmentOptions.fromJson(Json json) => EquipmentOptions(
        projects: {
          for (final p in (json['projects'] is List ? json['projects'] as List : const []))
            if (p is Map) asInt(p['id']): '${p['code']} · ${p['name']}',
        },
        users: {
          for (final u in (json['users'] is List ? json['users'] as List : const []))
            if (u is Map) asInt(u['id']): asString(u['name']),
        },
        conditions: {
          for (final c in (json['conditions'] is List ? json['conditions'] as List : const []))
            if (c is Map) asString(c['key']): asString(c['label']),
        },
      );
}

const equipmentStatusFilters = <(String?, String)>[
  (null, 'All'),
  ('available', 'Available'),
  ('checked_out', 'Out on sites'),
  ('overdue', 'Overdue'),
  ('maintenance', 'In repair'),
];
