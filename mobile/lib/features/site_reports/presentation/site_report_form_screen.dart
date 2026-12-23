import 'package:decimal/decimal.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/api/json.dart';
import '../../../core/api/refs.dart';
import '../../../core/format/formatters.dart';
import '../../../core/offline/outbox.dart';
import '../../../core/util/data_revision.dart';
import '../../../core/widgets/common.dart';
import '../../../core/widgets/graphics.dart';
import '../../auth/data/auth_controller.dart';
import '../../operations/data/ops_repository.dart';
import '../../operations/presentation/photo_proof.dart';
import '../data/site_reports_repository.dart';
import '../domain/site_report_models.dart';
import 'site_reports_screen.dart';

/// New site report, or ([id]) a draft / returned one to finish. Works with no signal for a new report.
class SiteReportFormScreen extends ConsumerStatefulWidget {
  const SiteReportFormScreen({super.key, this.id});
  final int? id;

  @override
  ConsumerState<SiteReportFormScreen> createState() => _SiteReportFormScreenState();
}

class _Line {
  final used = TextEditingController();
  final counted = TextEditingController();
  final note = TextEditingController();

  /// True while [counted] holds the calculated balance, not a figure somebody counted.
  bool calculated = true;

  void calculate(Decimal available) {
    if (calculated) counted.text = siteLineLeft(available, used.text.trim());
  }

  /// The physical count, or empty: a calculated balance is never sent as a count.
  String get count => calculated ? '' : counted.text.trim();

  void dispose() {
    used.dispose();
    counted.dispose();
    note.dispose();
  }
}

class _SiteReportFormScreenState extends ConsumerState<SiteReportFormScreen> {
  final _form = GlobalKey<FormState>();
  final _texts = {for (final k in siteReportSections.keys) k: TextEditingController()};
  final _workers = TextEditingController();
  final _weather = TextEditingController();
  final _lines = <int, _Line>{};
  final _photos = <(String, PickedPhoto)>[];
  final _key = newIdempotencyKey();

  CodedRef? _project;
  String _type = 'daily';
  DateTime _date = DateUtils.dateOnly(DateTime.now());
  SiteReport? _report; // the saved report being edited
  Object? _loadError;
  bool _busy = false;
  bool _submitting = false; // notes and the work done are only required when submitting

  /// The text filled in from the daily reports, so it is replaced with the next period unless the person changed it.
  Map<String, String> _prefilled = const {};

  bool get _editing => widget.id != null;
  bool get _daily => _type == 'daily';
  SiteReportKey? get _formKey => _editing || _project == null ? null : (projectId: _project!.id, type: _type, date: Formatters.ymd(_date));

  @override
  void initState() {
    super.initState();
    if (_editing) _load();
  }

  @override
  void dispose() {
    for (final c in [..._texts.values, _workers, _weather]) {
      c.dispose();
    }
    for (final l in _lines.values) {
      l.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loadError = null);
    try {
      final r = await ref.read(siteReportsRepositoryProvider).detail(widget.id!);
      if (!mounted) return;
      setState(() {
        _report = r;
        _type = r.summary.type;
        _project = r.summary.project;
        for (final e in _texts.entries) {
          e.value.text = r.texts[e.key]!;
        }
        _workers.text = r.workers?.toString() ?? '';
        _weather.text = r.weather ?? '';
        final f = ref.read(formattersProvider);
        for (final m in r.materials) {
          final l = _line(m.item.id);
          if (m.wasUsed) l.used.text = f.qty(m.used).replaceAll(',', '');
          l.calculated = m.counted == null;
          if (m.counted != null) l.counted.text = f.qty(m.counted).replaceAll(',', '');
          l.calculate(m.available);
          l.note.text = m.note ?? '';
        }
      });
    } catch (e) {
      if (mounted) setState(() => _loadError = e);
    }
  }

  _Line _line(int itemId) => _lines.putIfAbsent(itemId, _Line.new);

  void _choose(VoidCallback change) => setState(() {
    change();
    // Quantities belong to the day and site they were typed for.
    for (final l in _lines.values) {
      l.used.clear();
      l.counted.clear();
      l.calculated = true;
      l.note.clear();
    }
  });

  void _prefill(Map<String, String> texts) {
    for (final e in _texts.entries) {
      if (e.value.text.isEmpty || e.value.text == _prefilled[e.key]) e.value.text = texts[e.key] ?? '';
    }
    _prefilled = texts;
  }

  Future<void> _pickDate() async {
    final today = DateUtils.dateOnly(DateTime.now());
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: today.subtract(const Duration(days: 365)),
      lastDate: today,
      helpText: _daily ? 'Day of the report' : 'Any day in the ${_type == 'weekly' ? 'week' : 'month'}',
    );
    if (picked != null && picked != _date) _choose(() => _date = picked);
  }

  Future<void> _addPhoto() async {
    final kind = await showModalBottomSheet<String>(
      context: context,
      builder: (context) => SafeArea(
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const ListTile(title: Text('What does the photo show?')),
              for (final k in siteReportPhotoKinds.entries)
                ListTile(key: Key('photo-kind-${k.key}'), title: Text(k.value), onTap: () => Navigator.pop(context, k.key)),
            ],
          ),
        ),
      ),
    );
    if (kind == null || !mounted) return;
    if (_photos.where((p) => p.$1 == kind).length >= siteReportPhotosPerKind) {
      showSnack(context, 'At most $siteReportPhotosPerKind photos of each kind at a time.', error: true);
      return;
    }
    final photo = await pickPhoto(context, ref);
    if (photo != null && mounted) setState(() => _photos.add((kind, photo)));
  }

  Json _content(List<SiteMaterial> materials) => {
    for (final e in _texts.entries) e.key: e.value.text.trim(),
    'weather': _weather.text.trim(),
    if (_workers.text.trim().isNotEmpty) 'workers': int.parse(_workers.text.trim()),
    'lines': [
      for (final l in _inputs(materials))
        if (!l.isEmpty) l.toJson(),
    ],
  };

  List<SiteLineInput> _inputs(List<SiteMaterial> materials) => [
    if (_daily)
      for (final m in materials)
        SiteLineInput(
          itemId: m.item.id,
          used: _line(m.item.id).used.text.trim(),
          counted: _line(m.item.id).count,
          note: _line(m.item.id).note.text.trim(),
        ),
  ];

  bool _hasProof() =>
      _photos.any((p) => p.$1 == 'balance' || p.$1 == 'used') ||
      (_report?.proof.photos.any((p) => p.kindLabel == siteReportPhotoKinds['balance'] || p.kindLabel == siteReportPhotoKinds['used']) ?? false);

  Future<void> _save(List<SiteMaterial> materials, {required bool submit}) async {
    FocusScope.of(context).unfocus();
    _submitting = submit;
    if (!_form.currentState!.validate()) {
      showSnack(context, 'Please fix the highlighted fields.', error: true);
      return;
    }
    if (submit && _inputs(materials).any((l) => !l.isEmpty) && !_hasProof()) {
      showSnack(context, 'Add at least one photo of the materials used or the balance left on site.', error: true);
      return;
    }
    setState(() => _busy = true);
    final repo = ref.read(siteReportsRepositoryProvider);
    try {
      if (_editing) {
        await _saveExisting(repo, materials, submit: submit);
        return;
      }
      final (report, problem) = await repo.create(
        project: _project!,
        type: _type,
        date: Formatters.ymd(_date),
        content: _content(materials),
        photos: _photos,
        submit: submit,
        idempotencyKey: _key,
      );
      if (!mounted) return;
      ref.read(dataRevisionProvider.notifier).bump();
      showSnack(
        context,
        problem != null ? 'Saved as a draft. $problem' : '${report.summary.reportNo} ${submit ? 'submitted' : 'saved as a draft'}',
        error: problem != null,
      );
      context.pushReplacement('/site-reports/${report.summary.id}');
    } on SavedOffline catch (s) {
      if (!mounted) return;
      showSnack(context, s.message);
      context.canPop() ? context.pop() : context.go('/site-reports');
    } catch (e) {
      if (mounted) showSnack(context, ApiException.messageOf(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Each step is kept when a later one fails, so trying again never repeats a photo.
  Future<void> _saveExisting(SiteReportsRepository repo, List<SiteMaterial> materials, {required bool submit}) async {
    final id = widget.id!;
    _report = await repo.update(id, _content(materials), seenAt: _report!.updatedAt);
    while (_photos.isNotEmpty) {
      final (kind, photo) = _photos.first;
      await ref.read(opsRepositoryProvider).addPhoto('/site-reports/$id', photo, kind: kind);
      _photos.removeAt(0);
    }
    if (submit) await repo.submit(id);
    if (!mounted) return;
    ref.read(dataRevisionProvider.notifier).bump();
    showSnack(context, '${_report!.summary.reportNo} ${submit ? 'submitted' : 'saved'}');
    context.canPop() ? context.pop() : context.go('/site-reports/$id');
  }

  @override
  Widget build(BuildContext context) {
    if (_editing) {
      if (_loadError != null) {
        return Scaffold(appBar: AppBar(title: const Text('Site report')), body: ErrorView(error: _loadError!, onRetry: _load));
      }
      if (_report == null) return Scaffold(appBar: AppBar(title: const Text('Site report')), body: const SkeletonList(count: 3));
      return _scaffold(title: _report!.summary.reportNo, head: [_editHead(_report!)], materials: _report!.materials, ready: true);
    }
    final projects = ref.watch(siteReportProjectsProvider);
    final key = _formKey;
    if (key != null) {
      ref.listen(siteReportFormProvider(key), (_, next) {
        final form = next.value;
        if (form != null && !next.isLoading) _prefill(form.texts);
      });
    }
    final form = key == null ? null : ref.watch(siteReportFormProvider(key));
    return projects.when(
      loading: () => Scaffold(appBar: AppBar(title: const Text('New site report')), body: const SkeletonList(count: 3)),
      error: (e, _) => Scaffold(
        appBar: AppBar(title: const Text('New site report')),
        body: ErrorView(error: e, onRetry: () => ref.invalidate(siteReportProjectsProvider)),
      ),
      data: (list) {
        if (_project == null && list.length == 1) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted && _project == null) setState(() => _project = list.first);
          });
        }
        final existing = form?.value?.existingId;
        return _scaffold(
          title: 'New site report',
          head: [
            _chooser(list, form?.value),
            if (form != null && form.isLoading) const LinearProgressIndicator(),
            if (form != null && form.hasError)
              Card(
                child: ListTile(
                  leading: const Icon(Icons.cloud_off_outlined),
                  title: const Text('The materials on site could not be loaded'),
                  subtitle: Text('${ApiException.messageOf(form.error!)} You can still write the report and save a draft.'),
                  trailing: IconButton(
                    tooltip: 'Try again',
                    icon: const Icon(Icons.refresh),
                    onPressed: () => ref.invalidate(siteReportFormProvider(key!)),
                  ),
                ),
              ),
            if (existing != null)
              Card(
                child: ListTile(
                  leading: const Icon(Icons.assignment_turned_in_outlined),
                  title: const Text('This report was already started'),
                  subtitle: const Text('The site team shares one report for each period.'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => context.pushReplacement('/site-reports/$existing'),
                ),
              ),
          ],
          materials: form?.value?.materials ?? const [],
          ready: key != null && existing == null && !form!.isLoading,
        );
      },
    );
  }

  Widget _editHead(SiteReport r) => Card(
    child: ListTile(
      title: Text('${r.summary.typeLabel} · ${r.summary.periodLabel}'),
      subtitle: Text([r.summary.project?.label, if (r.summary.status == 'returned') 'Returned: ${r.reviewComment ?? ''}'].whereType<String>().join('\n')),
    ),
  );

  Widget _chooser(List<CodedRef> projects, SiteReportForm? form) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (projects.isEmpty) const Text('You are not assigned to an open site.'),
      DropdownButtonFormField<CodedRef>(
        key: ValueKey('project-${_project?.id}'),
        initialValue: _project,
        isExpanded: true,
        decoration: const InputDecoration(labelText: 'Site', prefixIcon: Icon(Icons.apartment_outlined)),
        items: [for (final p in projects) DropdownMenuItem(value: p, child: Text(p.label, overflow: TextOverflow.ellipsis))],
        onChanged: _busy ? null : (v) => _choose(() => _project = v),
      ),
      const SizedBox(height: 12),
      Wrap(
        spacing: 8,
        runSpacing: 4,
        children: [
          for (final (value, label) in SiteReportFilters.types)
            if (value != null)
              ChoiceChip(
                key: Key('site-report-type-$value'),
                label: Text(label),
                selected: _type == value,
                onSelected: _busy ? null : (_) => _choose(() => _type = value),
              ),
        ],
      ),
      const SizedBox(height: 12),
      InkWell(
        onTap: _busy ? null : _pickDate,
        borderRadius: BorderRadius.circular(10),
        child: InputDecorator(
          decoration: InputDecoration(
            labelText: _daily ? 'Day' : (_type == 'weekly' ? 'Week' : 'Month'),
            prefixIcon: const Icon(Icons.event_outlined),
            suffixIcon: const Icon(Icons.arrow_drop_down),
          ),
          child: Text(form?.periodLabel ?? ref.watch(formattersProvider).date(Formatters.ymd(_date))),
        ),
      ),
      if (!_daily && form != null)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            form.dailyReports == 0
                ? 'No daily report was submitted for this period, so there are no materials to add up.'
                : 'Materials, balance and photos are added up from ${form.dailyReports} daily report(s). The text starts with what they say; shorten it as you like.',
          ),
        ),
    ],
  );

  Widget _scaffold({required String title, required List<Widget> head, required List<SiteMaterial> materials, required bool ready}) {
    final gap = const SizedBox(height: 14);
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          // Not a lazy list: every field must exist to be validated.
          padding: const EdgeInsets.all(16),
          child: ResponsiveCenter(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ...head,
                if (ready) ...[
                  if (_daily) ...[
                    const SectionTitle('Materials used and balance', icon: Icons.inventory_2_outlined),
                    if (materials.isNotEmpty) const MaterialBarLegend(),
                    if (materials.isEmpty) const Text('No materials have been issued to this site up to this day.'),
                    for (final m in materials)
                      Padding(
                        key: ValueKey(m.item.id),
                        padding: const EdgeInsets.only(bottom: 10),
                        child: _MaterialInput(material: m, line: _line(m.item.id), enabled: !_busy, noteRequired: () => _submitting),
                      ),
                  ],
                  const SectionTitle('Report', icon: Icons.edit_note),
                  for (final e in siteReportSections.entries) ...[
                    TextFormField(
                      key: Key('site-report-${e.key}'),
                      controller: _texts[e.key],
                      enabled: !_busy,
                      minLines: 2,
                      maxLines: 8,
                      textCapitalization: TextCapitalization.sentences,
                      inputFormatters: [LengthLimitingTextInputFormatter(20000)],
                      decoration: InputDecoration(labelText: e.key == 'work_done' ? e.value : '${e.value} (optional)', alignLabelWithHint: true, prefixIcon: Icon(siteReportIcons[e.key])),
                      validator: e.key != 'work_done'
                          ? null
                          : (v) => _submitting && (v ?? '').trim().isEmpty ? 'Describe the work done' : null,
                    ),
                    gap,
                  ],
                  TextFormField(
                    controller: _workers,
                    enabled: !_busy,
                    keyboardType: TextInputType.number,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(5)],
                    decoration: const InputDecoration(labelText: 'Workers on site (optional)', prefixIcon: Icon(Icons.groups_outlined)),
                  ),
                  gap,
                  TextFormField(
                    controller: _weather,
                    enabled: !_busy,
                    inputFormatters: [LengthLimitingTextInputFormatter(100)],
                    decoration: const InputDecoration(labelText: 'Weather (optional)', prefixIcon: Icon(Icons.cloud_outlined)),
                  ),
                  SectionTitle(
                    'Photos',
                    icon: Icons.photo_camera_outlined,
                    trailing: TextButton.icon(
                      key: const Key('site-report-add-photo'),
                      onPressed: _busy ? null : _addPhoto,
                      icon: const Icon(Icons.add_a_photo_outlined),
                      label: const Text('Add photo'),
                    ),
                  ),
                  if (_report?.proof.photos.isNotEmpty ?? false) Text('${_report!.proof.photos.length} already on the report.'),
                  if (_photos.isEmpty && _daily) const Text('When materials were used, add a photo of the balance left or of the materials used.'),
                  if (_photos.isNotEmpty) ...[
                    const SizedBox(height: 8),
                    PhotoGrid(
                      children: [
                        for (final (i, p) in _photos.indexed)
                          Card(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                AspectRatio(
                                  aspectRatio: 4 / 3,
                                  child: Stack(
                                    fit: StackFit.expand,
                                    children: [
                                      PickedPhotoThumb(photo: p.$2),
                                      Align(
                                        alignment: Alignment.topRight,
                                        child: IconButton(
                                          tooltip: 'Remove photo',
                                          onPressed: _busy ? null : () => setState(() => _photos.removeAt(i)),
                                          icon: const CircleAvatar(
                                            radius: 14,
                                            backgroundColor: Color(0xCC0F172A),
                                            foregroundColor: Colors.white,
                                            child: Icon(Icons.close, size: 18),
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                                Padding(
                                  padding: const EdgeInsets.fromLTRB(10, 8, 10, 10),
                                  child: Text(
                                    siteReportPhotoKinds[p.$1]!,
                                    style: Theme.of(context).textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w700),
                                  ),
                                ),
                              ],
                            ),
                          ),
                      ],
                    ),
                  ],
                ],
              ],
            ),
          ),
        ),
      ),
      bottomNavigationBar: !ready
          ? null
          : SafeArea(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (_busy) const LinearProgressIndicator(minHeight: 3),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                    child: ResponsiveCenter(
                      child: Wrap(
                        spacing: 10,
                        runSpacing: 8,
                        alignment: WrapAlignment.end,
                        children: [
                          OutlinedButton(
                            key: const Key('site-report-draft'),
                            onPressed: _busy ? null : () => _save(materials, submit: false),
                            child: const Text('Save draft'),
                          ),
                          FilledButton.icon(
                            key: const Key('site-report-submit'),
                            onPressed: _busy ? null : () => _save(materials, submit: true),
                            icon: const Icon(Icons.send),
                            label: const Text('Submit report'),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}

/// One material: what is on site, and fields for what was used, what was counted and a note.
class _MaterialInput extends ConsumerWidget {
  const _MaterialInput({required this.material, required this.line, required this.enabled, required this.noteRequired});
  final SiteMaterial material;
  final _Line line;
  final bool enabled;
  final bool Function() noteRequired;

  static String? _qty(String? v) =>
      (v ?? '').trim().isEmpty || RegExp(r'^\d{1,11}(\.\d{1,3})?$').hasMatch(v!.trim()) ? null : 'Enter a valid number';

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final f = ref.watch(formattersProvider);
    final theme = Theme.of(context);
    final m = material;
    Widget number(String id, String label, TextEditingController c, ValueChanged<String> onChanged, {String? helper}) => TextFormField(
      key: Key('site-report-$id-${m.item.id}'),
      controller: c,
      enabled: enabled,
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))],
      decoration: InputDecoration(labelText: label, helperText: helper, helperMaxLines: 3),
      onChanged: onChanged,
      validator: _qty,
    );
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: ListenableBuilder(
          listenable: Listenable.merge([line.used, line.counted]),
          builder: (context, _) {
            final why = siteLineNeedsNote(m.available, line.used.text.trim(), line.count);
            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(m.item.name, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                Text('On site: ${f.qty(m.available.toString())} ${m.item.unit}'),
                Text(
                  'Before ${f.qty(m.opening)} · received ${f.qty(m.received)} · returned ${f.qty(m.returned)}',
                  style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                ),
                const SizedBox(height: 10),
                MaterialBar(
                  available: m.available.toDouble(),
                  used: double.tryParse(line.used.text.trim()) ?? 0,
                  left: double.tryParse(line.count),
                ),
                const SizedBox(height: 14),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(child: number('used', 'Used', line.used, (_) => line.calculate(m.available))),
                    const SizedBox(width: 10),
                    Expanded(
                      child: number(
                        'counted',
                        'Counted left',
                        line.counted,
                        (v) => line.calculated = v.trim().isEmpty, // emptied: calculated again
                        helper: line.calculated && line.counted.text.isNotEmpty ? 'Calculated. Edit if you counted.' : null,
                      ),
                    ),
                  ],
                ),
                if (why != null || line.note.text.isNotEmpty) ...[
                  const SizedBox(height: 10),
                  TextFormField(
                    key: Key('site-report-note-${m.item.id}'),
                    controller: line.note,
                    enabled: enabled,
                    inputFormatters: [LengthLimitingTextInputFormatter(500)],
                    decoration: InputDecoration(labelText: 'Note', helperText: why, helperMaxLines: 3),
                    validator: (v) => why != null && noteRequired() && (v ?? '').trim().isEmpty ? why : null,
                  ),
                ],
              ],
            );
          },
        ),
      ),
    );
  }
}
