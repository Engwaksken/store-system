import '../../../core/api/json.dart';
import '../../../core/format/formatters.dart';

/// How a report value is shown: a whole count, money, a quantity, a percentage or text as sent.
enum ValueFormat {
  count,
  money,
  qty,
  percent,
  text;

  static ValueFormat parse(String? s) => switch (s) {
    'money' => ValueFormat.money,
    'qty' => ValueFormat.qty,
    'percent' => ValueFormat.percent,
    'text' => ValueFormat.text,
    _ => ValueFormat.count,
  };

  /// Full value for labels and tooltips.
  String format(Formatters f, Object? raw) => switch (this) {
    ValueFormat.count => raw is num ? f.count(raw) : f.qty(asDecimalString(raw)),
    ValueFormat.money => f.money(asDecimalString(raw)),
    ValueFormat.qty => f.qty(asDecimalString(raw)),
    ValueFormat.percent => raw == null ? '-' : percentText(raw is num ? raw.toDouble() : double.tryParse('$raw') ?? 0),
    ValueFormat.text => asString(raw),
  };

  /// Short value for tight chart labels; money keeps its currency.
  String formatShort(Formatters f, double value) => switch (this) {
    ValueFormat.money =>
      value.abs() < 100000 ? f.money(value.toStringAsFixed(2)) : '${f.currency} ${f.compact(value)}'.trim(),
    ValueFormat.percent => percentText(value),
    _ => value.abs() < 100000 ? f.qty(value.toString()) : f.compact(value),
  };
}

/// 87.5 -> "87.5%", 100.0 -> "100%".
String percentText(double v) {
  final s = v.toStringAsFixed(1);
  return '${s.endsWith('.0') ? s.substring(0, s.length - 2) : s}%';
}

/// One bar / slice. [raw] keeps the API value (int or decimal string) for exact display.
class ChartPoint {
  const ChartPoint({required this.label, required this.value, required this.raw, this.tone = ''});
  final String label;
  final double value;
  final Object? raw;

  /// `ok | bad | gold | navy | pending | approved | rejected | partial | muted | ""`.
  final String tone;

  factory ChartPoint.fromJson(Json json) {
    final raw = json['value'];
    final value = raw is num ? raw.toDouble() : double.tryParse('$raw') ?? 0;
    return ChartPoint(label: asString(json['label']), value: value, raw: raw, tone: asString(json['tone']));
  }
}

enum ChartType {
  donut,
  bar,
  column;

  static ChartType parse(String? s) => switch (s) {
    'donut' => ChartType.donut,
    'column' => ChartType.column,
    _ => ChartType.bar,
  };
}

class ReportChart {
  const ReportChart({
    required this.key,
    required this.title,
    required this.subtitle,
    required this.type,
    required this.format,
    required this.series,
  });

  final String key;
  final String title;
  final String subtitle;
  final ChartType type;
  final ValueFormat format;
  final List<ChartPoint> series;

  double get total => series.fold(0, (s, p) => s + p.value);
  bool get isEmpty => series.every((p) => p.value <= 0);

  factory ReportChart.fromJson(Json json) => ReportChart(
    key: asString(json['key']),
    title: asString(json['title']),
    subtitle: asString(json['subtitle']),
    type: ChartType.parse(asStringOrNull(json['type'])),
    format: ValueFormat.parse(asStringOrNull(json['format'])),
    series: asList(json['series'], ChartPoint.fromJson),
  );
}

class ReportKpi {
  const ReportKpi({
    required this.key,
    required this.label,
    required this.value,
    required this.format,
    required this.tone,
  });
  final String key;
  final String label;
  final Object? value;
  final ValueFormat format;
  final String tone;

  factory ReportKpi.fromJson(Json json) => ReportKpi(
    key: asString(json['key']),
    label: asString(json['label']),
    value: json['value'],
    format: ValueFormat.parse(asStringOrNull(json['format'])),
    tone: asString(json['tone']),
  );
}

class ReportSummary {
  const ReportSummary({required this.days, required this.periodLabel, required this.kpis, required this.charts});
  final int days;
  final String periodLabel;
  final List<ReportKpi> kpis;
  final List<ReportChart> charts;

  ReportChart? chart(String key) => charts.where((c) => c.key == key).firstOrNull;

  factory ReportSummary.fromJson(Json json) {
    final period = asMap(json['period']);
    return ReportSummary(
      days: asInt(period['days'], 30),
      periodLabel: asString(period['label']),
      kpis: asList(json['kpis'], ReportKpi.fromJson),
      charts: asList(json['charts'], ReportChart.fromJson),
    );
  }
}

// ---------------------------------------------------------------- full reports (same definitions as the web)

/// One report in the catalogue (`GET /reports/catalog`).
class ReportEntry {
  const ReportEntry({required this.key, required this.title, required this.description, required this.group});
  final String key;
  final String title;
  final String description;
  final String group;

  factory ReportEntry.fromJson(Json json) => ReportEntry(
    key: asString(json['key']),
    title: asString(json['title']),
    description: asString(json['description']),
    group: asString(json['group']),
  );
}

class ReportGroup {
  const ReportGroup({required this.key, required this.name, required this.reports});
  final String key;
  final String name;
  final List<ReportEntry> reports;
}

/// Reports the user may open, in the web's groups and order; empty groups left out.
class ReportCatalog {
  const ReportCatalog(this.groups);
  final List<ReportGroup> groups;

  bool get isEmpty => groups.isEmpty;

  factory ReportCatalog.fromJson(Json json) {
    final reports = asList(json['reports'], ReportEntry.fromJson);
    return ReportCatalog([
      for (final g in asList(json['groups'], (j) => j))
        if (reports.any((r) => r.group == asString(g['key'])))
          ReportGroup(
            key: asString(g['key']),
            name: asString(g['name']),
            reports: reports.where((r) => r.group == asString(g['key'])).toList(),
          ),
    ]);
  }
}

/// `text | money | qty | percent | badge`.
enum ColumnKind {
  text,
  money,
  qty,
  percent,
  badge;

  static ColumnKind parse(String? s) => ColumnKind.values.where((k) => k.name == s).firstOrNull ?? ColumnKind.text;

  bool get isNumber => this == money || this == qty || this == percent;
}

class ReportColumn {
  const ReportColumn(this.label, this.kind);
  final String label;
  final ColumnKind kind;
}

/// How a row is shown as a card: column indexes chosen by the report.
class ReportCardSpec {
  const ReportCardSpec({required this.title, this.subtitle, this.badge, this.status, this.figures = const []});
  final int title;
  final int? subtitle;
  final int? badge;
  final int? status;
  final List<int> figures;

  factory ReportCardSpec.fromJson(Json json) => ReportCardSpec(
    title: asInt(json['title']),
    subtitle: asIntOrNull(json['subtitle']),
    badge: asIntOrNull(json['badge']),
    status: asIntOrNull(json['status']),
    figures: [for (final f in (json['figures'] as List? ?? const [])) asInt(f)],
  );
}

class ProjectOption {
  const ProjectOption(this.id, this.code, this.name);
  final int id;
  final String code;
  final String name;
}

/// A store a report can be narrowed to.
class StoreOption {
  const StoreOption(this.id, this.code, this.name);
  final int id;
  final String code;
  final String name;
}

/// A period preset (`this_month`, `last_quarter`...); the empty key is "All time".
class PeriodOption {
  const PeriodOption(this.key, this.label);
  final String key;
  final String label;
}

/// One run of a report (`GET /reports/{key}`): the same rows, totals and figures as the web page.
class ReportTable {
  const ReportTable({
    required this.key,
    required this.title,
    required this.description,
    required this.note,
    required this.columns,
    required this.rows,
    required this.totals,
    required this.kpis,
    required this.chart,
    required this.card,
    required this.filters,
    required this.projects,
    this.stores = const [],
    this.periods = const [],
    this.links = const {},
    required this.webUrl,
    required this.exportPath,
    required this.generatedAt,
  });

  final String key;
  final String title;
  final String description;
  final String? note;
  final List<ReportColumn> columns;
  final List<List<Object?>> rows;

  /// Column index -> decimal total.
  final Map<int, String> totals;
  final List<ReportKpi> kpis;
  final ReportChart? chart;
  final ReportCardSpec card;
  final List<String> filters;
  final List<ProjectOption> projects;
  final List<StoreOption> stores;
  final List<PeriodOption> periods;

  /// Row index -> the record's screen in the app (e.g. `/item/5`), for rows the user may open.
  final Map<int, String> links;
  final String webUrl;
  final String exportPath;
  final DateTime? generatedAt;

  /// A cell as the user reads it.
  String cell(Formatters f, List<Object?> row, int i) {
    final v = i < row.length ? row[i] : null;
    return switch (columns[i].kind) {
      ColumnKind.money => v == null ? '-' : f.money(asDecimalString(v)),
      ColumnKind.qty => v == null ? '-' : f.qty(asDecimalString(v)),
      ColumnKind.percent => v == null ? '-' : percentText(v is num ? v.toDouble() : double.tryParse('$v') ?? 0),
      _ => asString(v),
    };
  }

  factory ReportTable.fromJson(Json json) {
    final columns = [
      for (final c in asList(json['columns'], (j) => j))
        ReportColumn(asString(c['label']), ColumnKind.parse(asStringOrNull(c['kind']))),
    ];
    return ReportTable(
      key: asString(json['key']),
      title: asString(json['title']),
      description: asString(json['description']),
      note: asStringOrNull(json['note']),
      columns: columns,
      rows: [for (final r in (json['rows'] as List? ?? const [])) List<Object?>.from(r as List)],
      totals: {for (final e in asMap(json['totals']).entries) int.parse(e.key): asString(e.value)},
      kpis: asList(json['kpis'], ReportKpi.fromJson),
      chart: asMapOrNull(json['chart']) == null ? null : ReportChart.fromJson(asMap(json['chart'])),
      card: json['card'] is Map ? ReportCardSpec.fromJson(asMap(json['card'])) : const ReportCardSpec(title: 0),
      filters: [for (final f in (json['filters'] as List? ?? const [])) asString(f)],
      projects: [
        for (final p in asList(asMap(json['options'])['projects'], (j) => j))
          ProjectOption(asInt(p['id']), asString(p['code']), asString(p['name'])),
      ],
      stores: [
        for (final s in asList(asMap(json['options'])['stores'], (j) => j))
          StoreOption(asInt(s['id']), asString(s['code']), asString(s['name'])),
      ],
      periods: [
        for (final p in asList(asMap(json['options'])['periods'], (j) => j))
          PeriodOption(asString(p['key']), asString(p['label'])),
      ],
      links: {for (final e in asMap(json['links']).entries) int.parse(e.key): asString(e.value)},
      webUrl: asString(json['web_url']),
      exportPath: asString(json['export_path']),
      generatedAt: asDateTimeOrNull(json['generated_at']),
    );
  }
}
