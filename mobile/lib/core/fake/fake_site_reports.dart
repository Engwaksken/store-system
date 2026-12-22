part of 'fake_backend.dart';

/// Site reports for fake mode (same shapes as the server, simplified: material received is fixed, the balance is
/// received minus used).
class _FakeSiteReports {
  _FakeSiteReports(this.b);
  final FakeBackend b;

  final reports = <Map<String, dynamic>>[];
  final _keys = <String, Map<String, dynamic>>{};

  static const _forbidden = FakeResponse(403, {'message': 'This action is unauthorized.'});
  static const _notFound = FakeResponse(404, {'message': 'Not found.'});
  static const _types = {'daily': 'Daily', 'weekly': 'Weekly', 'monthly': 'Monthly'};
  static const _statuses = {
    'draft': ('Draft', 'muted'),
    'submitted': ('With the project manager', 'pending'),
    'returned': ('Returned', 'rejected'),
    'accepted': ('Accepted', 'approved'),
    'sent': ('Sent to the Overall Manager', 'approved'),
  };
  static const _kinds = {'balance': 'Balance on site', 'used': 'Materials used', 'progress': 'Work progress', 'challenge': 'Challenge'};
  static const _textKeys = ['work_done', 'successes', 'challenges', 'next_plan', 'weather', 'workers'];

  /// item id -> received on every site.
  static const _received = {1: 40, 5: 120};

  void seed() {
    final yesterday = b._now.subtract(const Duration(days: 1));
    reports.add({
      ..._blank(1, 5, 'daily', FakeBackend._ymd(yesterday)),
      'status': 'submitted',
      'submitted_by': 5,
      'work_done': 'Formwork for the first-floor slab.',
      'challenges': 'Mixer stopped for two hours.',
      'workers': 14,
      'lines': [
        {'item_id': 1, 'used_qty': '12'},
      ],
    });
    _photo(reports.last, 5, 'balance');
  }

  Map<String, dynamic> _blank(int projectId, int userId, String type, String date) => {
    'id': reports.length + 1,
    'project_id': projectId,
    'author': userId,
    'type': type,
    'date': date,
    'status': 'draft',
    'lines': const <Map<String, dynamic>>[],
    'photos': <Map<String, dynamic>>[],
    'rev': 1,
  };

  bool _is(int userId, String can) => b._can(userId, can);
  bool _open(Map<String, dynamic> r) => r['status'] == 'draft' || r['status'] == 'returned';

  FakeResponse? handle(
    String method,
    List<String> segs,
    int userId,
    Map<String, dynamic> query,
    Map<String, dynamic> json,
    Map<String, String> fields,
    Map<String, FakeUpload> files,
  ) {
    if (segs.first != 'site-reports') return null;
    if (!_is(userId, 'view_site_reports')) return _forbidden;
    if (segs.length == 1) {
      return method == 'GET' ? _list(query) : _create(userId, fields.isEmpty ? json : FakeBackend._unflatten(fields), files);
    }
    if (segs[1] == 'options') return _options(userId, query);
    final r = reports.where((x) => '${x['id']}' == segs[1]).firstOrNull;
    if (r == null) return _notFound;
    final manager = _is(userId, 'approve_requests');
    switch ((method, segs.length > 2 ? segs[2] : '')) {
      case ('GET', ''):
        break;
      case ('PUT', ''):
        if (!_open(r)) return _forbidden;
        if (json['seen_at'] != null && json['seen_at'] != _updated(r)) return const FakeResponse(409, {'message': 'Someone changed this report.'});
        _fill(r, json);
      case ('DELETE', ''):
        reports.remove(r);
        return const FakeResponse(204);
      case ('POST', 'photos'):
        final upload = files['photo'];
        if (upload == null) throw _Validation({'photo': ['Choose a photo.']});
        _photo(r, userId, fields['kind']!);
        return FakeResponse(201, {'data': _proof(r)});
      case ('POST', 'submit'):
        final error = _submit(r, userId);
        if (error != null) return FakeResponse(409, {'message': error});
      case ('POST', 'review'):
        if (!manager || r['status'] != 'submitted') return _forbidden;
        r.addAll({'status': json['decision'], 'reviewed_by': userId, 'review_comment': json['comment']});
      case ('POST', 'send'):
        if (!manager || !['submitted', 'accepted'].contains(r['status'])) return _forbidden;
        r.addAll({'status': 'sent', 'manager_summary': json['manager_summary'], 'sent_at': FakeBackend._iso(b._now)});
      default:
        return _notFound;
    }
    return FakeResponse(200, {'data': _detail(r, userId)});
  }

  FakeResponse _list(Map<String, dynamic> query) {
    bool same(Map<String, dynamic> r, String key) => '${query[key] ?? ''}'.isEmpty || r[key] == query[key];
    final list = reports.reversed.where((r) => same(r, 'status') && same(r, 'type')).map(_summary).toList();
    return FakeResponse(200, b._paginate(list, query));
  }

  FakeResponse _options(int userId, Map<String, dynamic> query) {
    final out = <String, dynamic>{'projects': b._projects, 'today': FakeBackend._ymd(b._now)};
    final projectId = int.tryParse('${query['project_id'] ?? ''}');
    if (projectId != null) {
      final type = '${query['type']}';
      final dailies = type == 'daily' ? const <Map<String, dynamic>>[] : _dailies(projectId);
      out['form'] = {
        'period_label': '${query['date']}',
        'existing_id': _existing(projectId, type, '${query['date']}')?['id'],
        'materials': type == 'daily' ? _materials(const []) : const <Object>[],
        'texts': {
          for (final k in _textKeys.take(4)) k: dailies.map((d) => d[k]).whereType<String>().map((t) => 'Daily: $t').join('\n'),
        },
        'daily_reports': dailies.length,
      };
    }
    return FakeResponse(200, out);
  }

  List<Map<String, dynamic>> _dailies(int projectId) =>
      reports.where((r) => r['project_id'] == projectId && r['type'] == 'daily' && r['status'] != 'draft').toList();

  Map<String, dynamic>? _existing(int projectId, String type, String date) =>
      reports.where((r) => r['project_id'] == projectId && r['type'] == type && r['date'] == date).firstOrNull;

  FakeResponse _create(int userId, Map<String, dynamic> json, Map<String, FakeUpload> files) {
    final key = '${json['idempotency_key']}';
    final again = _keys[key];
    if (again != null) return FakeResponse(201, {'data': _detail(again, userId), 'submit_error': null});
    final projectId = json['project_id'] as int;
    if (_existing(projectId, '${json['type']}', '${json['date']}') != null) {
      return const FakeResponse(409, {'message': 'This report was already started.'});
    }
    final r = _blank(projectId, userId, '${json['type']}', '${json['date']}');
    _fill(r, json);
    reports.add(r);
    _keys[key] = r;
    for (final f in files.keys) {
      _photo(r, userId, f.replaceFirst('photos_', '').split('[').first);
    }
    final error = '${json['submit']}' == '1' ? _submit(r, userId) : null;
    return FakeResponse(201, {'data': _detail(r, userId), 'submit_error': error});
  }

  void _fill(Map<String, dynamic> r, Map<String, dynamic> json) {
    for (final k in _textKeys) {
      if (json.containsKey(k)) r[k] = json[k];
    }
    r['lines'] = ((json['lines'] as List?) ?? const []).cast<Map<String, dynamic>>();
    r['rev'] = (r['rev'] as int) + 1;
  }

  String? _submit(Map<String, dynamic> r, int userId) {
    if ('${r['work_done'] ?? ''}'.isEmpty) return 'Describe the work done before submitting.';
    if ((r['lines'] as List).isNotEmpty && !(r['photos'] as List).any((p) => ['balance', 'used'].contains((p as Map)['kind']))) {
      return 'Add at least one photo of the materials used or the balance left on site.';
    }
    r.addAll({'status': _is(userId, 'approve_requests') ? 'accepted' : 'submitted', 'submitted_by': userId});
    return null;
  }

  void _photo(Map<String, dynamic> r, int userId, String kind) {
    final id = 9000 + (r['id'] as int) * 100 + (r['photos'] as List).length;
    (r['photos'] as List).add({
      'id': id,
      'kind': kind,
      'kind_label': _kinds[kind],
      'caption': null,
      'mime': 'image/png',
      'url': '${b.baseUrl}/photos/$id',
      'by': b._users[userId]!['name'],
      'at': FakeBackend._iso(b._now),
    });
  }

  List<Map<String, dynamic>> _materials(List<Map<String, dynamic>> lines) => [
    for (final e in _received.entries)
      () {
        final line = lines.where((l) => '${l['item_id']}' == '${e.key}').firstOrNull;
        Decimal? qty(String k) => Decimal.tryParse('${line?[k] ?? ''}');
        final received = Decimal.fromInt(e.value);
        final used = qty('used_qty') ?? Decimal.zero;
        final expected = received - used;
        final counted = qty('counted_qty');
        return {
          'item': b._ops._itemRef(e.key),
          'opening': '0.000',
          'received': FakeBackend._fmtQty(received),
          'returned': '0.000',
          'used': FakeBackend._fmtQty(used),
          'expected': FakeBackend._fmtQty(expected),
          'counted': counted == null ? null : FakeBackend._fmtQty(counted),
          'difference': FakeBackend._fmtQty((counted ?? expected) - expected),
          'balance': FakeBackend._fmtQty(counted ?? expected),
          'note': line?['note'],
        };
      }(),
  ];

  String _updated(Map<String, dynamic> r) => FakeBackend._iso(b._now.add(Duration(seconds: r['rev'] as int)));
  Map<String, dynamic>? _who(Object? id) => id == null ? null : b._ops._person(id as int);

  Map<String, dynamic> _summary(Map<String, dynamic> r) => {
    'id': r['id'],
    'report_no': 'SR-${b._now.year}-${'${r['id']}'.padLeft(5, '0')}',
    'type': r['type'],
    'type_label': _types[r['type']],
    'period_start': r['date'],
    'period_end': r['date'],
    'period_label': r['date'],
    'status': r['status'],
    'status_label': _statuses[r['status']]!.$1,
    'status_tone': _statuses[r['status']]!.$2,
    'project': b._projects.firstWhere((p) => p['id'] == r['project_id']),
    'author': _who(r['author']),
    'updated_at': _updated(r),
  };

  Map<String, dynamic> _proof(Map<String, dynamic> r) => {
    'photos': [...r['photos'] as List],
    'can_add_photo': _open(r),
    'photo_kinds': [for (final e in _kinds.entries) {'key': e.key, 'label': e.value}],
  };

  Map<String, dynamic> _detail(Map<String, dynamic> r, int userId) {
    final manager = _is(userId, 'approve_requests');
    final dailies = r['type'] == 'daily' ? const <Map<String, dynamic>>[] : _dailies(r['project_id'] as int);
    return {
      ..._summary(r),
      for (final k in _textKeys) k: r[k],
      'submitted_by': _who(r['submitted_by']),
      'submitted_at': r['submitted_by'] == null ? null : FakeBackend._iso(b._now),
      'reviewed_by': _who(r['reviewed_by']),
      'review_comment': r['review_comment'],
      'sent_at': r['sent_at'],
      'manager_summary': r['manager_summary'],
      'materials': _materials([...(r['lines'] as List).cast<Map<String, dynamic>>(), for (final d in dailies) ...(d['lines'] as List).cast<Map<String, dynamic>>()]),
      'daily_reports': dailies.map(_summary).toList(),
      'can': {
        'edit': _open(r),
        'delete': r['status'] == 'draft' && r['author'] == userId,
        'review': manager && r['status'] == 'submitted',
        'send': manager && ['submitted', 'accepted'].contains(r['status']),
      },
      ..._proof(r),
    };
  }
}
