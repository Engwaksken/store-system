import 'package:decimal/decimal.dart';

import '../../../core/api/json.dart';
import '../../../core/api/refs.dart';
import '../../operations/domain/ops_models.dart';
import '../../requests/domain/request_models.dart';

class SiteReportFilters {
  static const types = <(String?, String)>[(null, 'All'), ('daily', 'Daily'), ('weekly', 'Weekly'), ('monthly', 'Monthly')];
  static const statuses = <(String?, String)>[
    (null, 'Any status'),
    ('draft', 'Draft'),
    ('submitted', 'With the PM'),
    ('returned', 'Returned'),
    ('accepted', 'Accepted'),
    ('sent', 'Sent on'),
  ];
}

/// What a photo on a site report shows (`photo_kinds` of the server, needed before the report exists).
const siteReportPhotoKinds = <String, String>{
  'balance': 'Balance on site',
  'used': 'Materials used',
  'progress': 'Work progress',
  'challenge': 'Challenge',
};

/// Photos of one kind the server takes together with a new report.
const siteReportPhotosPerKind = 4;

class SiteReportSummary {
  const SiteReportSummary({
    required this.id,
    required this.reportNo,
    required this.type,
    required this.typeLabel,
    required this.periodLabel,
    required this.status,
    required this.statusLabel,
    required this.statusTone,
    this.project,
    this.author,
  });

  final int id;
  final String reportNo;
  final String type;
  final String typeLabel;
  final String periodLabel;
  final String status;
  final String statusLabel;
  final String statusTone;
  final CodedRef? project;
  final NamedRef? author;

  bool get isDaily => type == 'daily';

  factory SiteReportSummary.fromJson(Json j) => SiteReportSummary(
    id: asInt(j['id']),
    reportNo: asString(j['report_no']),
    type: asString(j['type']),
    typeLabel: asString(j['type_label']),
    periodLabel: asString(j['period_label']),
    status: asString(j['status']),
    statusLabel: asString(j['status_label']),
    statusTone: asString(j['status_tone'], 'muted'),
    project: CodedRef.maybe(j['project']),
    author: NamedRef.maybe(j['author']),
  );
}

/// One material on the site over the report's period. Quantities stay decimal strings.
class SiteMaterial {
  const SiteMaterial({
    required this.item,
    required this.opening,
    required this.received,
    required this.returned,
    required this.used,
    this.counted,
    required this.difference,
    required this.balance,
    this.note,
  });

  final ItemRef item;
  final String opening;
  final String received;
  final String returned;
  final String used;
  final String? counted;
  final String difference;
  final String balance;
  final String? note;

  static Decimal _d(String v) => Decimal.tryParse(v) ?? Decimal.zero;

  /// On site before anything was used that day.
  Decimal get available => _d(opening) + _d(received) - _d(returned);
  bool get wasUsed => _d(used) > Decimal.zero;
  bool get hasDifference => _d(difference) != Decimal.zero;

  factory SiteMaterial.fromJson(Json j) => SiteMaterial(
    item: ItemRef.fromJson(asMap(j['item'])),
    opening: asDecimalString(j['opening']) ?? '0',
    received: asDecimalString(j['received']) ?? '0',
    returned: asDecimalString(j['returned']) ?? '0',
    used: asDecimalString(j['used']) ?? '0',
    counted: asDecimalString(j['counted']),
    difference: asDecimalString(j['difference']) ?? '0',
    balance: asDecimalString(j['balance']) ?? '0',
    note: asStringOrNull(j['note']),
  );
}

class SiteReportCan {
  const SiteReportCan({this.edit = false, this.delete = false, this.review = false, this.send = false});
  final bool edit;
  final bool delete;
  final bool review;
  final bool send;

  factory SiteReportCan.fromJson(Json j) =>
      SiteReportCan(edit: asBool(j['edit']), delete: asBool(j['delete']), review: asBool(j['review']), send: asBool(j['send']));
}

/// The written parts of a report, in the order they are filled in.
const siteReportSections = <String, String>{
  'work_done': 'Work done',
  'successes': 'Successes',
  'challenges': 'Challenges',
  'next_plan': 'Plan for the next period',
};

Map<String, String> _texts(Json j) => {for (final k in siteReportSections.keys) k: asString(j[k])};

class SiteReport {
  const SiteReport({
    required this.summary,
    required this.texts,
    this.weather,
    this.workers,
    this.submittedBy,
    this.submittedAt,
    this.reviewedBy,
    this.reviewComment,
    this.sentAt,
    this.managerSummary,
    required this.materials,
    required this.dailyReports,
    required this.proof,
    required this.can,
    this.updatedAt,
  });

  final SiteReportSummary summary;
  final Map<String, String> texts;
  final String? weather;
  final int? workers;
  final NamedRef? submittedBy;
  final String? submittedAt;
  final NamedRef? reviewedBy;
  final String? reviewComment;
  final String? sentAt;
  final String? managerSummary;
  final List<SiteMaterial> materials;
  final List<SiteReportSummary> dailyReports;
  final PhotoProof proof;
  final SiteReportCan can;

  /// Raw ISO string, sent back as `seen_at` so an edit by a colleague is never overwritten.
  final String? updatedAt;

  factory SiteReport.fromJson(Json j) => SiteReport(
    summary: SiteReportSummary.fromJson(j),
    texts: _texts(j),
    weather: asStringOrNull(j['weather']),
    workers: asIntOrNull(j['workers']),
    submittedBy: NamedRef.maybe(j['submitted_by']),
    submittedAt: asStringOrNull(j['submitted_at']),
    reviewedBy: NamedRef.maybe(j['reviewed_by']),
    reviewComment: asStringOrNull(j['review_comment']),
    sentAt: asStringOrNull(j['sent_at']),
    managerSummary: asStringOrNull(j['manager_summary']),
    materials: asList(j['materials'], SiteMaterial.fromJson),
    dailyReports: asList(j['daily_reports'], SiteReportSummary.fromJson),
    proof: PhotoProof.fromJson(j),
    can: SiteReportCan.fromJson(asMap(j['can'])),
    updatedAt: asStringOrNull(j['updated_at']),
  );
}

/// What the form needs for one site and period.
class SiteReportForm {
  const SiteReportForm({required this.periodLabel, this.existingId, required this.materials, required this.texts, required this.dailyReports});
  final String periodLabel;
  final int? existingId;
  final List<SiteMaterial> materials;

  /// A weekly / monthly report starts with what the daily ones say.
  final Map<String, String> texts;
  final int dailyReports;

  factory SiteReportForm.fromJson(Json j) => SiteReportForm(
    periodLabel: asString(j['period_label']),
    existingId: asIntOrNull(j['existing_id']),
    materials: asList(j['materials'], SiteMaterial.fromJson),
    texts: _texts(asMap(j['texts'])),
    dailyReports: asInt(j['daily_reports']),
  );
}

/// What was typed for one material.
class SiteLineInput {
  const SiteLineInput({required this.itemId, this.used = '', this.counted = '', this.note = ''});
  final int itemId;
  final String used;
  final String counted;
  final String note;

  bool get isEmpty => used.isEmpty && counted.isEmpty && note.isEmpty;

  Json toJson() => {
    'item_id': itemId,
    if (used.isNotEmpty) 'used_qty': used,
    if (counted.isNotEmpty) 'counted_qty': counted,
    if (note.isNotEmpty) 'note': note,
  };
}

/// What should be left of [available] after [used]; empty when nothing (valid) was typed or more was used than was there.
String siteLineLeft(Decimal available, String used) {
  final u = Decimal.tryParse(used);
  return u == null || u > available ? '' : (available - u).toString();
}

/// Why [used] / [counted] needs a note on a material with [available] on site, or null when it adds up.
String? siteLineNeedsNote(Decimal available, String used, String counted) {
  final u = Decimal.tryParse(used) ?? Decimal.zero;
  final left = available - u;
  if (left < Decimal.zero) return 'More than was on site ($available): explain';
  final c = Decimal.tryParse(counted);
  if (c != null && c != left) return 'Should be $left left: explain';
  return null;
}
