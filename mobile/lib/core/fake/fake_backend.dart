import 'dart:convert';
import 'dart:math';

import 'package:decimal/decimal.dart';
import 'package:flutter/foundation.dart' show visibleForTesting;

part 'fake_site_reports.dart';
part 'fake_store_ops.dart';

/// Response produced by [FakeBackend.handle].
class FakeResponse {
  const FakeResponse(this.status, [this.body, this.contentType = 'application/json', this.bytes]);
  final int status;
  final Object? body;
  final String contentType;
  final List<int>? bytes;
}

/// A file uploaded through the fake multipart endpoint.
class FakeUpload {
  const FakeUpload({required this.filename, required this.length});
  final String filename;
  final int length;
}

/// In-memory implementation of the API contract (docs/API.md), used with
/// `--dart-define=USE_FAKE_API=true` and by widget tests.
///
/// Sign in with any e-mail and the password [password]:
/// * an address containing `engineer` -> Site Engineer (no approvals, no stock value);
/// * containing `new` -> must change password first;
/// * containing `deactivated` -> 403 deactivated;
/// * containing `twostep` -> asks for an authenticator code; [twoFactorCode] is accepted;
/// * anything else -> Project Manager with every permission.
class FakeBackend {
  /// Authenticator code the fake server accepts for `twostep` accounts.
  static const twoFactorCode = '123456';

  FakeBackend({DateTime? now, this.baseUrl = 'https://store.kemmytech.com/api/v1'})
      : _now = now ?? DateTime.now() {
    _seed();
    _ops.seed();
    _siteReports.seed();
  }

  static const password = 'password1';

  /// Used to build absolute `receipt_url`s, like the real server does.
  final String baseUrl;

  /// Settings > Mobile app on the server: sent by `/branding` as `api_base_url`.
  String? announcedApiUrl;

  /// Simulates no signal: every request fails as a lost connection (tests and demo).
  bool offline = false;

  final DateTime _now;
  final _tokens = <String, int>{}; // token -> user id
  final _biometricKeys = <String, int>{}; // device key -> user id
  final _users = <int, Map<String, dynamic>>{};
  final _passwords = <int, String>{};
  final _projects = <Map<String, dynamic>>[];
  final _stores = <Map<String, dynamic>>[];
  final _items = <Map<String, dynamic>>[];

  /// item id -> store id -> qty (Decimal).
  final _balances = <int, Map<int, Decimal>>{};
  final _requests = <Map<String, dynamic>>[];
  final _claims = <Map<String, dynamic>>[];
  final _notifications = <Map<String, dynamic>>[];
  final _categories = <Map<String, dynamic>>[];
  final _costCodes = <Map<String, dynamic>>[];
  final _feedback = <Map<String, dynamic>>[];

  /// user id -> assigned project ids.
  final _userProjects = <int, Set<int>>{};
  int _nextRequestId = 1;
  int _nextLineId = 1;
  int _nextClaimId = 1;
  int _nextFeedbackId = 1;
  int _tokenSeq = 1;
  late final _ops = _FakeStoreOps(this);
  late final _siteReports = _FakeSiteReports(this);

  // ---------------------------------------------------------------- routing

  FakeResponse handle({
    required String method,
    required String path,
    Map<String, dynamic> query = const {},
    Object? body,
    Map<String, String> fields = const {},
    Map<String, FakeUpload> files = const {},
    String? authorization,
  }) {
    final p = path.replaceFirst(RegExp(r'^/+'), '').replaceFirst(RegExp(r'/+$'), '');
    final segs = p.split('/');
    final json = body is Map ? body.cast<String, dynamic>() : <String, dynamic>{};

    if (method == 'GET' && p == 'branding') {
      return FakeResponse(200, {
        'company_name': 'Archways Holdings',
        'app_subtitle': 'Projects Management',
        'theme': {'primary': '#12243E', 'accent': '#D4A33A', 'action': '#0F766E'},
        'logo_url': null,
        'favicon_url': null,
        'api_base_url': announcedApiUrl,
      });
    }
    if (method == 'POST' && p == 'auth/login') return _login(json);
    if (method == 'POST' && p == 'auth/biometric-login') return _biometricLogin(json);
    if (method == 'POST' && p == 'auth/biometric-key/revoke') {
      _biometricKeys.remove('${json['key'] ?? ''}');
      return const FakeResponse(204);
    }

    final userId = _authUserId(authorization);
    if (userId == null) return const FakeResponse(401, {'message': 'Unauthenticated.'});
    final user = _users[userId]!;
    if (user['is_active'] == false) {
      return const FakeResponse(403, {'message': 'Your account has been deactivated.', 'code': 'deactivated'});
    }

    final passwordOpen = (method == 'GET' && p == 'me') ||
        (method == 'POST' && (p == 'auth/change-password' || p == 'auth/logout'));
    if (user['must_change_password'] == true && !passwordOpen) {
      return const FakeResponse(403, {
        'message': 'You must change your password before continuing.',
        'code': 'password_change_required',
      });
    }

    try {
      switch ((method, segs)) {
        case ('GET', ['me']):
          return FakeResponse(200, {'user': _userJson(userId)});
        case ('POST', ['auth', 'logout']):
          _tokens.remove(_bearer(authorization));
          return const FakeResponse(204);
        case ('POST', ['auth', 'change-password']):
          return _changePassword(userId, json);
        case ('PUT', ['me']):
          return _updateProfile(userId, json);
        case ('POST', ['me', 'biometric-key']):
          if ('${json['device_name'] ?? ''}'.isEmpty) throw _Validation({'device_name': ['The device name field is required.']});
          if (_biometricKeys[json['replace_key']] == userId) _biometricKeys.remove(json['replace_key']);
          final key = '${_tokenSeq++}|bio${Random().nextInt(1 << 30)}';
          _biometricKeys[key] = userId;
          return FakeResponse(201, {'key': key});
        case ('POST', ['me', 'avatar']):
          if (!files.containsKey('avatar')) throw _Validation({'avatar': ['Choose a photo.']});
          _users[userId]!['avatar_url'] = '$baseUrl/fake-avatars/$userId-${_tokenSeq++}.jpg';
          return FakeResponse(200, {'user': _userJson(userId)});
        case ('DELETE', ['me', 'avatar']):
          _users[userId]!['avatar_url'] = null;
          return FakeResponse(200, {'user': _userJson(userId)});
        case ('GET', ['dashboard']):
          return FakeResponse(200, _dashboard(userId));
        case ('GET', ['reports']):
          return FakeResponse(200, _reports(userId, query));
        case ('GET', ['reports', 'catalog']):
          return FakeResponse(200, _reportCatalog(userId));
        case ('GET', ['reports', final key, 'export']):
          // Every report downloads the same sample file here; the server builds the real PDF / Excel / CSV.
          if (key == 'project-cost' && !_can(userId, 'view_stock_value')) {
            return FakeResponse(403, {'message': 'You cannot open this report.'});
          }
          return FakeResponse(200, null, 'application/pdf', utf8.encode(_samplePdf));
        case ('GET', ['reports', 'stock']):
          return FakeResponse(200, _stockReport(userId, query));
        case ('GET', ['reports', 'project-cost']):
          if (!_can(userId, 'view_stock_value')) return FakeResponse(403, {'message': 'You cannot open this report.'});
          return FakeResponse(200, _projectCostReport(query));
        case ('GET', ['approvals']):
          return _approvals(userId, query);
        case ('GET', ['requests']):
          return _requestList(userId, query);
        case ('GET', ['requests', 'options']):
          return FakeResponse(200, {'projects': _projects});
        case ('POST', ['requests']):
          return _createRequest(userId, json);
        case ('GET', ['requests', final id]):
          return _withRequest(id, (r) => FakeResponse(200, {'data': _requestDetail(r, userId)}));
        case ('POST', ['requests', final id, 'decision']):
          return _withRequest(id, (r) => _decideRequest(r, userId, json));
        case ('POST', ['requests', final id, 'cancel']):
          return _withRequest(id, (r) => _cancelRequest(r, userId));
        case ('GET', ['items']):
          return _itemList(userId, query);
        case ('GET', ['items', final id]):
          return _itemDetail(userId, id);
        case ('GET', ['equipment']):
          return _equipmentList(userId, query);
        case ('GET', ['equipment', 'options']):
          return FakeResponse(200, {
            'projects': _projects,
            'users': [for (final u in _users.values) {'id': u['id'], 'name': u['name']}],
            'conditions': [for (final c in _eqConditions.entries) {'key': c.key, 'label': c.value}],
          });
        case ('GET', ['equipment', final id]):
          return _withEquipment(id, (e) => FakeResponse(200, {'data': _equipmentJson(e, userId, history: true)}));
        case ('POST', ['equipment', final id, final action]):
          return _withEquipment(id, (e) => _equipmentAct(e, userId, action, json));
        case ('GET', ['stores']):
          return FakeResponse(200, {'data': _stores});
        case ('GET', ['claims']):
          return _claimList(userId, query);
        case ('GET', ['claims', 'options']):
          return FakeResponse(200, {'projects': _projects, 'categories': _categories, 'cost_codes': _costCodes});
        case ('POST', ['claims']):
          return _createClaim(userId, fields, files);
        case ('GET', ['claims', final id]):
          return _withClaim(id, userId, (c) => FakeResponse(200, {'data': _claimJson(c, userId)}));
        case ('GET', ['claims', final id, 'receipt']):
          return _withClaim(id, userId, _receipt);
        case ('POST', ['claims', final id, 'decision']):
          return _withClaim(id, userId, (c) => _decideClaim(c, userId, json));
        case ('GET', ['notifications']):
          return _notificationList(userId, query);
        case ('POST', ['notifications', 'read-all']):
          for (final n in _notifications.where((n) => n['user_id'] == userId)) {
            n['read'] = true;
          }
          return const FakeResponse(204);
        case ('POST', ['notifications', final id, 'read']):
          final n = _notifications.where((n) => n['id'] == id && n['user_id'] == userId).firstOrNull;
          if (n == null) return const FakeResponse(404, {'message': 'Not found.'});
          n['read'] = true;
          return const FakeResponse(204);
        case ('GET', ['users']):
          return _admin(userId, () => _userList(query));
        case ('GET', ['users', 'options']):
          return _admin(userId, () => FakeResponse(200, _userOptions()));
        case ('POST', ['users']):
          return _admin(userId, () => _saveUser(userId, null, json));
        case ('GET', ['users', final id]):
          return _admin(userId, () => _withAccount(id, (u) => FakeResponse(200, {'data': _accountJson(u, withProjects: true)})));
        case ('PUT', ['users', final id]):
          return _admin(userId, () => _withAccount(id, (u) => _saveUser(userId, u, json)));
        case ('GET', ['feedback']):
          return _feedbackList(userId, query);
        case ('GET', ['feedback', 'options']):
          return FakeResponse(200, {
            'categories': [for (final e in _feedbackCategories.entries) {'value': e.key, 'label': e.value}],
            'statuses': [for (final e in _feedbackStatuses.entries) {'value': e.key, 'label': e.value}],
          });
        case ('POST', ['feedback']):
          return _sendFeedback(userId, json);
        case ('GET', ['feedback', final id]):
          return _withFeedback(id, userId, (f) => FakeResponse(200, {'data': _feedbackJson(f, userId)}));
        case ('POST', ['feedback', final id, 'respond']):
          if (!_can(userId, 'manage_feedback')) return const FakeResponse(403, {'message': 'This action is unauthorized.'});
          return _withFeedback(id, userId, (f) => _respondFeedback(f, userId, json));
      }
      switch ((method, segs)) {
        case ('POST', ['receipts', final id, 'photos']):
          return _ops.photoUpload(_ops.receipts, id, userId, fields, files, issue: false);
        case ('POST', ['issues', final id, 'photos']):
          return _ops.photoUpload(_ops.issues, id, userId, fields, files, issue: true);
        case ('GET', ['photos', _]):
          return const FakeResponse(200, null, 'image/png', _tinyPng);
        case ('POST', ['receipts']) when fields.isNotEmpty:
          // A receipt sent with a delivery-note photo arrives as a form.
          final res = _ops.handle(method, segs, userId, query, _unflatten(fields))!;
          final photo = files.entries.where((e) => e.key.startsWith('photos')).firstOrNull;
          if (photo != null && res.status == 201) {
            final r = _ops.receipts.last;
            _ops.addPhoto(r, userId, 'delivery_note', photo.value.filename);
            return FakeResponse(201, {'data': {...((res.body as Map)['data'] as Map), ..._ops.photosOf(r, userId)}, 'replayed': false});
          }
          return res;
      }
      final site = _siteReports.handle(method, segs, userId, query, json, fields, files);
      if (site != null) return site;
      final ops = _ops.handle(method, segs, userId, query, json);
      if (ops != null) return ops;
    } on _Validation catch (v) {
      return FakeResponse(422, {'message': v.errors.values.first.first, 'errors': v.errors});
    }
    return const FakeResponse(404, {'message': 'Not found.'});
  }

  String? _bearer(String? authorization) {
    if (authorization == null || !authorization.startsWith('Bearer ')) return null;
    return authorization.substring(7);
  }

  int? _authUserId(String? authorization) => _tokens[_bearer(authorization)];

  // ---------------------------------------------------------------- auth

  FakeResponse _login(Map<String, dynamic> json) {
    final email = '${json['email'] ?? ''}'.trim().toLowerCase();
    final pass = '${json['password'] ?? ''}';
    final errors = <String, List<String>>{};
    if (email.isEmpty) errors['email'] = ['The email field is required.'];
    if (pass.isEmpty) errors['password'] = ['The password field is required.'];
    if ('${json['device_name'] ?? ''}'.isEmpty) errors['device_name'] = ['The device name field is required.'];
    if (errors.isNotEmpty) return FakeResponse(422, {'message': errors.values.first.first, 'errors': errors});

    final int userId;
    if (email.contains('engineer')) {
      userId = 5;
    } else if (email.contains('new')) {
      userId = 9;
    } else if (email.contains('deactivated')) {
      return const FakeResponse(403, {'message': 'Your account has been deactivated.', 'code': 'deactivated'});
    } else {
      userId = 3;
    }
    if (_passwords[userId] != pass) {
      return const FakeResponse(422, {
        'message': 'These credentials do not match our records.',
        'errors': {
          'email': ['These credentials do not match our records.'],
        },
      });
    }
    if (email.contains('twostep')) {
      final code = '${json['code'] ?? ''}'.trim();
      if (code.isEmpty) {
        return const FakeResponse(401, {'message': 'Enter the 6-digit code from your authenticator app.', 'code': 'two_factor_required'});
      }
      if (code != twoFactorCode) {
        return const FakeResponse(422, {
          'message': 'That code is not right.',
          'errors': {
            'code': ['That code is not right.'],
          },
        });
      }
    }
    final token = '${_tokenSeq++}|fake${Random().nextInt(1 << 30)}';
    _tokens[token] = userId;
    return FakeResponse(200, {'token': token, 'user': _userJson(userId)});
  }

  FakeResponse _biometricLogin(Map<String, dynamic> json) {
    final userId = _biometricKeys['${json['key'] ?? ''}'];
    if (userId == null) {
      return const FakeResponse(401, {
        'message': 'Fingerprint sign-in is no longer set up for this phone. Sign in with your password.',
        'code': 'biometric_key_invalid',
      });
    }
    if (_users[userId]!['is_active'] == false) {
      return const FakeResponse(403, {'message': 'Your account has been deactivated.', 'code': 'deactivated'});
    }
    final token = '${_tokenSeq++}|fake${Random().nextInt(1 << 30)}';
    _tokens[token] = userId;
    return FakeResponse(200, {'token': token, 'user': _userJson(userId)});
  }

  /// Device keys currently accepted for [userId] (tests).
  int biometricKeyCount(int userId) => _biometricKeys.values.where((id) => id == userId).length;

  FakeResponse _changePassword(int userId, Map<String, dynamic> json) {
    final current = '${json['current_password'] ?? ''}';
    final next = '${json['password'] ?? ''}';
    final confirm = '${json['password_confirmation'] ?? ''}';
    final errors = <String, List<String>>{};
    if (current != _passwords[userId]) {
      errors['current_password'] = ['The password is incorrect.'];
    }
    if (next.length < 8) {
      errors['password'] = ['The password field must be at least 8 characters.'];
    } else if (!RegExp(r'[A-Za-z]').hasMatch(next) || !RegExp(r'\d').hasMatch(next)) {
      errors['password'] = ['The password field must contain at least one letter and one number.'];
    } else if (next == current) {
      errors['password'] = ['The new password must be different from the current one.'];
    } else if (next != confirm) {
      errors['password'] = ['The password field confirmation does not match.'];
    }
    if (errors.isNotEmpty) throw _Validation(errors);
    _passwords[userId] = next;
    _users[userId]!['must_change_password'] = false;
    final keep = json['keep_biometric_key'];
    _biometricKeys.removeWhere((key, id) => id == userId && key != keep);
    return FakeResponse(200, {'user': _userJson(userId)});
  }

  Map<String, dynamic> _userJson(int id) {
    final u = Map<String, dynamic>.from(_users[id]!);
    u.remove('is_active');
    return u;
  }

  bool _can(int userId, String key) => (_users[userId]!['can'] as Map)[key] == true;

  /// 1×1 PNG served for every fake photo.
  static const _tinyPng = <int>[
    0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A, 0x00, 0x00, 0x00, 0x0D, 0x49, 0x48, 0x44, 0x52, 0x00, 0x00, 0x00, 0x01, //
    0x00, 0x00, 0x00, 0x01, 0x08, 0x06, 0x00, 0x00, 0x00, 0x1F, 0x15, 0xC4, 0x89, 0x00, 0x00, 0x00, 0x0D, 0x49, 0x44, 0x41,
    0x54, 0x78, 0x9C, 0x63, 0xF8, 0xCF, 0xC0, 0xF0, 0x1F, 0x00, 0x05, 0x00, 0x01, 0xFF, 0x89, 0x99, 0x3D, 0x1D, 0x00, 0x00,
    0x00, 0x00, 0x49, 0x45, 0x4E, 0x44, 0xAE, 0x42, 0x60, 0x82,
  ];

  /// Form fields such as `lines[0][item_id]` back into JSON; whole numbers become ints (ids).
  static Map<String, dynamic> _unflatten(Map<String, String> fields) {
    final out = <String, dynamic>{};
    for (final e in fields.entries) {
      final parts = e.key.replaceAll(']', '').split('[');
      Object? node = out;
      for (var i = 0; i < parts.length; i++) {
        final last = i == parts.length - 1;
        final key = parts[i];
        final idx = int.tryParse(key);
        final value = last ? (RegExp(r'^\d+$').hasMatch(e.value) ? int.parse(e.value) : e.value) : null;
        if (node is Map<String, dynamic>) {
          if (last) {
            node[key] = value;
          } else {
            node = node.putIfAbsent(key, () => int.tryParse(parts[i + 1]) != null ? <dynamic>[] : <String, dynamic>{});
          }
        } else if (node is List && idx != null) {
          while (node.length <= idx) {
            node.add(int.tryParse(last ? '' : parts[i + 1]) != null ? <dynamic>[] : <String, dynamic>{});
          }
          if (last) {
            node[idx] = value;
          } else {
            node = node[idx];
          }
        }
      }
    }
    return out;
  }

  // ---------------------------------------------------------------- tools & equipment

  final _equipment = <Map<String, dynamic>>[];
  static const _eqConditions = {'good': 'Good', 'fair': 'Fair', 'poor': 'Poor', 'damaged': 'Damaged'};
  static const _eqStatuses = {
    'available': 'Available',
    'checked_out': 'Checked out',
    'maintenance': 'In maintenance',
    'lost': 'Lost',
    'retired': 'Retired',
  };

  FakeResponse _equipmentList(int userId, Map<String, dynamic> query) {
    if (!_can(userId, 'view_equipment')) return const FakeResponse(403, {'message': 'This action is unauthorized.'});
    final code = '${query['code'] ?? ''}'.trim().toLowerCase();
    final q = '${query['q'] ?? ''}'.trim().toLowerCase();
    final status = '${query['status'] ?? ''}';
    final list = _equipment.where((e) {
      if (code.isNotEmpty && '${e['asset_no']}'.toLowerCase() != code) return false;
      if (q.isNotEmpty && !'${e['asset_no']} ${e['name']}'.toLowerCase().contains(q)) return false;
      if (status == 'overdue') return _eqOverdue(e);
      return status.isEmpty || e['status'] == status;
    }).map((e) => _equipmentJson(e, userId)).toList();
    return FakeResponse(200, _paginate(list, query));
  }

  bool _eqOverdue(Map<String, dynamic> e) =>
      e['status'] == 'checked_out' && e['due_on'] != null && '${e['due_on']}'.compareTo(_ymd(DateTime.now())) < 0;

  FakeResponse _withEquipment(String id, FakeResponse Function(Map<String, dynamic>) f) {
    final e = _equipment.where((e) => '${e['id']}' == id).firstOrNull;
    return e == null ? const FakeResponse(404, {'message': 'Not found.'}) : f(e);
  }

  Map<String, dynamic> _equipmentJson(Map<String, dynamic> e, int userId, {bool history = false}) => {
        ...e,
        'status_label': _eqStatuses[e['status']],
        'overdue': _eqOverdue(e),
        'home_store': _stores.first,
        'project': _projects.where((p) => p['id'] == e['project_id']).firstOrNull,
        'can_operate': _can(userId, 'register_equipment'),
        if (history) 'history': (e['history'] as List).reversed.toList(),
      };

  FakeResponse _equipmentAct(Map<String, dynamic> e, int userId, String action, Map<String, dynamic> json) {
    if (!_can(userId, 'register_equipment')) return const FakeResponse(403, {'message': 'This action is unauthorized.'});
    const from = {
      'check-out': ['available'],
      'check-in': ['checked_out'],
      'repair': ['available'],
      'repaired': ['maintenance'],
      'lost': ['available', 'checked_out', 'maintenance'],
      'found': ['lost'],
      'retire': ['available', 'maintenance', 'lost'],
    };
    if (!(from[action]?.contains(e['status']) ?? false)) {
      return FakeResponse(409, {'message': '${e['asset_no']} is ${_eqStatuses[e['status']]}; it cannot be changed that way now.'});
    }
    final condition = json['condition'] as String?;
    final notes = json['notes'] as String?;
    String? holder;
    switch (action) {
      case 'check-out':
        final holderId = json['holder_id'] as int?;
        holder = holderId != null ? (_users[holderId]?['name'] as String?) : (json['holder_name'] as String?);
        if (json['project_id'] == null) throw _Validation({'project_id': ['Choose an open project.']});
        if ((holder ?? '').isEmpty) throw _Validation({'holder_name': ['Choose who takes it, or type their name.']});
        e.addAll({'status': 'checked_out', 'project_id': json['project_id'], 'holder': holder, 'holder_id': holderId, 'due_on': json['due_on']});
      case 'check-in':
        if (condition == 'damaged' && (notes ?? '').isEmpty) throw _Validation({'notes': ['Say what is damaged.']});
        holder = e['holder'] as String?;
        e.addAll({'status': condition == 'damaged' ? 'maintenance' : 'available', 'condition': condition, 'project_id': null, 'holder': null, 'holder_id': null, 'due_on': null});
      case 'repair':
        e['status'] = 'maintenance';
      case 'repaired' || 'found':
        e.addAll({'status': condition == 'damaged' ? 'maintenance' : 'available', 'condition': condition});
      case 'lost':
        e.addAll({'status': 'lost', 'project_id': null, 'holder': null, 'holder_id': null, 'due_on': null});
      case 'retire':
        e['status'] = 'retired';
    }
    (e['history'] as List).add({
      'type_label': const {
        'check-out': 'Checked out',
        'check-in': 'Returned',
        'repair': 'Sent for repair',
        'repaired': 'Repaired',
        'lost': 'Reported lost',
        'found': 'Found',
        'retire': 'Retired',
      }[action],
      'holder': holder,
      'condition': condition,
      'notes': notes,
      'by': _users[userId]!['name'],
      'at': _iso(DateTime.now()),
    });
    return FakeResponse(200, {'data': _equipmentJson(e, userId)});
  }

  // ---------------------------------------------------------------- dashboard

  Map<String, dynamic> _dashboard(int userId) {
    final awaiting = _requests.where((r) => _decisionStep(r, userId) != null).toList()
      ..sort((a, b) => (a['submitted_at'] as String? ?? '').compareTo(b['submitted_at'] as String? ?? ''));
    final mine = _requests
        .where((r) => r['requester']['id'] == userId &&
            !['cancelled', 'fully_issued', 'pm_rejected', 'overall_rejected'].contains(r['status']))
        .length;
    final low = _items.where((i) => _isLow(i, null)).length;
    final out = _items.where((i) => _isOut(i, null)).length;
    final cards = <Map<String, dynamic>>[
      if (_can(userId, 'approve_requests'))
        {'key': 'awaiting_me', 'label': 'Waiting for my approval', 'value': awaiting.length, 'tone': 'gold'},
      {'key': 'my_open_requests', 'label': 'My open requests', 'value': mine, 'tone': 'navy'},
      {'key': 'low_stock', 'label': 'Low-stock items', 'value': low, 'tone': low > 0 ? 'bad' : 'ok'},
      {'key': 'out_of_stock', 'label': 'Out of stock', 'value': out, 'tone': out > 0 ? 'bad' : 'ok'},
      ..._ops.dashboardCards(userId),
      if (_can(userId, 'decide_claims'))
        {
          'key': 'claims_awaiting',
          'label': 'Claims awaiting approval',
          'value': _claims.where((c) => c['status'] == 'submitted').length,
          'tone': 'gold',
        },
      // 'claims_unpaid' is only sent to people who pay claims (Owner/Admin, Accountant); no demo persona does.
    ];
    return {
      'cards': cards,
      'awaiting_me': awaiting.take(5).map(_requestSummary).toList(),
      'unread_notifications': _notifications.where((n) => n['user_id'] == userId && n['read'] != true).length,
    };
  }

  // ---------------------------------------------------------------- profile

  FakeResponse _updateProfile(int userId, Map<String, dynamic> json) {
    final user = _users[userId]!;
    final name = '${json['name'] ?? ''}'.trim();
    final email = '${json['email'] ?? ''}'.trim().toLowerCase();
    final phone = '${json['phone'] ?? ''}'.trim();
    final errors = <String, List<String>>{};
    if (name.isEmpty) errors['name'] = ['The name field is required.'];
    if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(email)) {
      errors['email'] = ['The email field must be a valid email address.'];
    } else if (_users.entries.any((e) => e.key != userId && '${e.value['email']}'.toLowerCase() == email)) {
      errors['email'] = ['The email has already been taken.'];
    } else if (email != '${user['email']}'.toLowerCase()) {
      final current = '${json['current_password'] ?? ''}';
      if (current.isEmpty) {
        errors['current_password'] = ['Enter your current password to change your e-mail.'];
      } else if (current != _passwords[userId]) {
        errors['current_password'] = ['The password is incorrect.'];
      }
    }
    if (errors.isNotEmpty) throw _Validation(errors);
    user
      ..['name'] = name
      ..['email'] = email
      ..['phone'] = phone.isEmpty ? null : phone;
    return FakeResponse(200, {'user': _userJson(userId)});
  }

  // ---------------------------------------------------------------- reports

  /// Same shape as the server's `GET /reports/catalog`. Finance reports follow the stock-value permission here.
  Map<String, dynamic> _reportCatalog(int userId) => {
    'groups': [
      {'key': 'stock', 'name': 'Stock', 'description': 'What is in the stores and how it moved.'},
      {
        'key': 'finance',
        'name': 'Project finance',
        'description': 'Spend against budget, by project, cost code and BOQ line.',
      },
    ],
    'reports': [
      {
        'key': 'stock',
        'title': 'Stock summary',
        'description': 'Balances, minimum levels and stock value per item.',
        'group': 'stock',
        'icon': 'fa-boxes-stacked',
      },
      if (_can(userId, 'view_stock_value'))
        {
          'key': 'project-cost',
          'title': 'Project budget vs cost',
          'description': 'Budget, actual and committed cost per project, with over-budget flags.',
          'group': 'finance',
          'icon': 'fa-scale-balanced',
        },
    ],
  };

  @visibleForTesting
  Map<String, dynamic> debugProjectCostReport() => _projectCostReport(const {});

  /// Same shape as the server's `GET /reports/stock`: one row per item, each opening the item; ?store_id narrows.
  Map<String, dynamic> _stockReport(int userId, Map<String, dynamic> query) {
    final storeId = int.tryParse('${query['store_id'] ?? ''}');
    final value = _can(userId, 'view_stock_value');
    final items = [..._items]..sort((a, b) => (a['name'] as String).compareTo(b['name'] as String));
    final rows = [
      for (final i in items)
        () {
          final onHand = storeId == null ? _totalOnHand(i['id'] as int) : (_balances[i['id']]?[storeId] ?? Decimal.zero);
          return [
            i['sku'],
            i['name'],
            i['category'],
            i['unit'],
            _fmtQty(onHand),
            i['min_level'],
            _isLow(i, null) ? 'LOW' : '',
            if (value) ...[i['avg_cost'], (onHand * Decimal.parse(i['avg_cost'] as String)).toStringAsFixed(2)],
          ];
        }(),
    ];
    final low = rows.where((r) => r[6] == 'LOW').length;
    final total = value ? rows.fold(Decimal.zero, (t, r) => t + Decimal.parse(r[8] as String)).toStringAsFixed(2) : null;
    return {
      'key': 'stock',
      'title': 'Stock summary',
      'description': 'Balances, minimum levels and stock value per item.',
      'group': 'stock',
      'note':
          'Without a store filter, quantities are company-wide. Minimum level and LOW status always use company-wide stock.',
      'columns': [
        for (final l in ['SKU', 'Item', 'Category', 'Unit']) {'label': l, 'kind': 'text'},
        {'label': 'On hand', 'kind': 'qty'},
        {'label': 'Min level', 'kind': 'qty'},
        {'label': 'Status', 'kind': 'badge'},
        if (value) ...[
          {'label': 'Avg cost (UGX)', 'kind': 'money'},
          {'label': 'Stock value (UGX)', 'kind': 'money'},
        ],
      ],
      'rows': rows,
      'totals': {'8': ?total},
      'links': {for (final (n, i) in items.indexed) '$n': '/item/${i['id']}'},
      'kpis': [
        {'key': 'items', 'label': 'Items', 'value': rows.length, 'format': 'count', 'tone': 'navy', 'icon': 'fa-boxes-stacked'},
        {
          'key': 'low',
          'label': 'Below minimum level',
          'value': low,
          'format': 'count',
          'tone': low > 0 ? 'bad' : '',
          'icon': 'fa-triangle-exclamation',
        },
        if (total != null)
          {'key': 'value', 'label': 'Stock value', 'value': total, 'format': 'money', 'tone': 'gold', 'icon': 'fa-coins'},
      ],
      'chart': null,
      'card': {
        'title': 1,
        'subtitle': 0,
        'badge': 6,
        'figures': value ? [4, 5, 8] : [4, 5],
      },
      'filters': ['store'],
      'generated_at': _now.toIso8601String(),
      'web_url': 'https://example.test/reports/stock',
      'export_path': '/reports/stock/export',
      'options': {'stores': _stores, 'periods': const [], 'projects': const []},
    };
  }

  /// Same shape as the server's `GET /reports/project-cost`.
  Map<String, dynamic> _projectCostReport(Map<String, dynamic> query) {
    const figures = {
      1: ['120000000.00', '74500000.00', '18000000.00', '92500000.00', '22000000.00', '5500000.00', 95.4, 'WARN'],
      2: ['80000000.00', '61000000.00', '9500000.00', '70500000.00', '18000000.00', '-8500000.00', 110.6, 'OVER'],
      3: ['45000000.00', '12000000.00', '3000000.00', '15000000.00', '4000000.00', '26000000.00', 42.2, ''],
    };
    final only = int.tryParse('${query['project_id'] ?? ''}');
    // Code, project, status, then budget, materials, expenses, actual, committed, uncommitted, actual+committed %, flag.
    final table = [
      for (final p in _projects)
        if (only == null || p['id'] == only) [p['code'], p['name'], 'active', ...figures[p['id']]!],
    ];
    String sum(int i) => table.fold(Decimal.zero, (t, r) => t + Decimal.parse(r[i] as String)).toStringAsFixed(2);
    final money = ['Budget', 'Materials (net)', 'Cash expenses', 'Actual cost', 'Committed', 'Uncommitted budget'];
    return {
      'key': 'project-cost',
      'title': 'Project budget vs cost',
      'description': 'Budget, actual and committed cost per project, with over-budget flags.',
      'group': 'finance',
      'note':
          'Actual = materials issued (net of returns) + cash expenses. Committed = approved POs not yet received + approved claims not yet paid.',
      'columns': [
        {'label': 'Code', 'kind': 'text'},
        {'label': 'Project', 'kind': 'text'},
        {'label': 'Status', 'kind': 'badge'},
        for (final m in money) {'label': m, 'kind': 'money'},
        {'label': 'Actual+committed', 'kind': 'percent'},
        {'label': 'Flag', 'kind': 'badge'},
      ],
      'rows': table,
      'totals': {for (var i = 3; i <= 8; i++) '$i': sum(i)},
      'kpis': [
        {'key': 'budget', 'label': 'Budget', 'value': sum(3), 'format': 'money', 'tone': 'navy', 'icon': 'fa-wallet'},
        {'key': 'actual', 'label': 'Actual cost', 'value': sum(6), 'format': 'money', 'tone': '', 'icon': 'fa-coins'},
        {
          'key': 'committed',
          'label': 'Committed',
          'value': sum(7),
          'format': 'money',
          'tone': 'gold',
          'icon': 'fa-file-signature',
        },
        {
          'key': 'over_warn',
          'label': 'Over / near budget',
          'value': '${table.where((r) => r[10] == 'OVER').length} / ${table.where((r) => r[10] == 'WARN').length}',
          'format': 'text',
          'tone': table.any((r) => r[10] == 'OVER') ? 'bad' : '',
          'icon': 'fa-triangle-exclamation',
        },
      ],
      'chart': {
        'key': 'budget_used',
        'title': 'Budget used',
        'subtitle': 'Actual + committed as a share of each budget, highest first',
        'type': 'bar',
        'format': 'percent',
        'series': [
          for (final r in [...table]..sort((a, b) => (b[9] as num).compareTo(a[9] as num)))
            {
              'label': r[0],
              'value': r[9],
              'tone': switch (r[10]) {
                'OVER' => 'bad',
                'WARN' => 'gold',
                _ => 'navy',
              },
            },
        ],
      },
      'card': {
        'title': 1,
        'subtitle': 0,
        'badge': 10,
        'status': 2,
        'figures': [3, 6, 7, 9],
      },
      'filters': ['project'],
      'generated_at': _now.toIso8601String(),
      'web_url': 'https://example.test/reports/project-cost',
      'export_path': '/reports/project-cost/export',
      'options': {'projects': _projects},
    };
  }

  /// Same shape as the server's `GET /reports`: KPIs and chart series for the period.
  Map<String, dynamic> _reports(int userId, Map<String, dynamic> query) {
    final asked = int.tryParse('${query['days'] ?? ''}') ?? 30;
    final days = const [7, 30, 90, 365].contains(asked) ? asked : 30;
    final to = _now;
    final from = DateTime(to.year, to.month, to.day).subtract(Duration(days: days - 1));
    final label = days == 365 ? 'Last 12 months' : 'Last $days days';
    final value = _can(userId, 'view_stock_value');

    final active = _items.where((i) => i['is_active'] == true).toList();
    final out = active.where((i) => _isOut(i, null)).length;
    final low = active
        .where((i) => !_isOut(i, null) && Decimal.parse(i['min_level'] as String) > Decimal.zero && _isLow(i, null))
        .length;

    final byCat = <String, double>{};
    for (final i in active) {
      final v = value ? (_totalOnHand(i['id'] as int) * Decimal.parse(i['avg_cost'] as String)).toDouble() : 1.0;
      byCat.update(i['category'] as String, (x) => x + v, ifAbsent: () => v);
    }
    final cats = byCat.entries.where((e) => e.value > 0).toList()..sort((a, b) => b.value.compareTo(a.value));

    final visible = _requests.where((r) {
      final created = DateTime.parse(r['created_at'] as String);
      if (created.isBefore(from)) return false;
      return _can(userId, 'approve_requests') || r['requester']['id'] == userId;
    }).toList();
    final statusCounts = <String, int>{};
    for (final r in visible) {
      statusCounts.update(r['status'] as String, (x) => x + 1, ifAbsent: () => 1);
    }

    final buckets = <(String, DateTime, DateTime)>[];
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    if (days <= 7) {
      for (var d = from; !d.isAfter(to); d = d.add(const Duration(days: 1))) {
        buckets.add((weekdays[d.weekday - 1], d, d.add(const Duration(days: 1))));
      }
    } else if (days <= 31) {
      for (var d = from; !d.isAfter(to); d = d.add(const Duration(days: 7))) {
        buckets.add(('${d.day} ${months[d.month - 1]}', d, d.add(const Duration(days: 7))));
      }
    } else {
      for (var d = DateTime(from.year, from.month); !d.isAfter(to); d = DateTime(d.year, d.month + 1)) {
        buckets.add(('${months[d.month - 1]} ${d.year % 100}', d, DateTime(d.year, d.month + 1)));
      }
    }

    final issued = <String, Decimal>{};
    for (final r in visible.where((r) => ['partially_issued', 'fully_issued'].contains(r['status']))) {
      for (final l in (r['lines'] as List).cast<Map<String, dynamic>>()) {
        final q = Decimal.parse(l['issued_qty'] as String);
        if (q <= Decimal.zero) continue;
        final key = '${l['item']['name']} (${l['item']['unit']})';
        issued.update(key, (x) => x + q, ifAbsent: () => q);
      }
    }
    final topIssued = issued.entries.toList()..sort((a, b) => b.value.compareTo(a.value));

    final claims = _claims.where((c) {
      final on = DateTime.parse(c['incurred_on'] as String);
      if (on.isBefore(from)) return false;
      return _can(userId, 'decide_claims') || c['claimant']['id'] == userId;
    }).toList();
    String claimSum(String? status) => claims
        .where((c) => status == null || c['status'] == status)
        .fold(Decimal.zero, (s, c) => s + Decimal.parse(c['amount'] as String))
        .toStringAsFixed(2);

    return {
      'period': {'days': days, 'from': _ymd(from), 'to': _ymd(to), 'label': label},
      'kpis': [
        {'key': 'active_items', 'label': 'Active items', 'value': active.length, 'format': 'count', 'tone': 'navy'},
        {'key': 'out_of_stock', 'label': 'Out of stock', 'value': out, 'format': 'count', 'tone': out > 0 ? 'bad' : 'ok'},
        {'key': 'low_stock', 'label': 'Low stock', 'value': low, 'format': 'count', 'tone': low > 0 ? 'gold' : 'ok'},
        if (value)
          {
            'key': 'stock_value',
            'label': 'Stock value',
            'value': byCat.values.fold(0.0, (a, b) => a + b).toStringAsFixed(2),
            'format': 'money',
            'tone': 'navy',
          },
        {'key': 'requests', 'label': 'Requests raised', 'value': visible.length, 'format': 'count', 'tone': 'navy'},
        if (_can(userId, 'view_claims'))
          {'key': 'claims_amount', 'label': 'Claims submitted', 'value': claimSum(null), 'format': 'money', 'tone': 'gold'},
      ],
      'charts': [
        {
          'key': 'stock_status',
          'title': 'Stock status',
          'subtitle': 'Active items by stock level, all stores',
          'type': 'donut',
          'format': 'count',
          'series': [
            {'label': 'In stock', 'value': active.length - out - low, 'tone': 'ok'},
            {'label': 'Low stock', 'value': low, 'tone': 'gold'},
            {'label': 'Out of stock', 'value': out, 'tone': 'bad'},
          ],
        },
        {
          'key': value ? 'stock_value_by_category' : 'items_by_category',
          'title': value ? 'Stock value by category' : 'Items by category',
          'subtitle': value ? 'On hand × average cost' : 'Active items in the catalogue',
          'type': 'bar',
          'format': value ? 'money' : 'count',
          'series': [
            for (final e in cats.take(8)) {'label': e.key, 'value': value ? e.value.toStringAsFixed(2) : e.value.round()},
          ],
        },
        {
          'key': 'requests_by_status',
          'title': 'Requests by status',
          'subtitle': label,
          'type': 'bar',
          'format': 'count',
          'series': [
            for (final e in _statusMeta.entries)
              if ((statusCounts[e.key] ?? 0) > 0) {'label': e.value.$1, 'value': statusCounts[e.key], 'tone': e.value.$2},
          ],
        },
        {
          'key': 'requests_over_time',
          'title': 'Requests over time',
          'subtitle': label,
          'type': 'column',
          'format': 'count',
          'series': [
            for (final (l, a, b) in buckets)
              {
                'label': l,
                'value': visible.where((r) {
                  final t = DateTime.parse(r['created_at'] as String);
                  return !t.isBefore(a) && t.isBefore(b);
                }).length,
              },
          ],
        },
        if (_can(userId, 'approve_requests'))
          {
            'key': 'top_issued_items',
            'title': 'Most issued items',
            'subtitle': 'Quantity issued, ${label.toLowerCase()}',
            'type': 'bar',
            'format': 'qty',
            'series': [for (final e in topIssued.take(8)) {'label': e.key, 'value': _fmtQty(e.value)}],
          },
        if (_can(userId, 'view_claims'))
          {
            'key': 'claims_by_status',
            'title': 'Expense claims',
            'subtitle': 'Amount by status, ${label.toLowerCase()}',
            'type': 'donut',
            'format': 'money',
            'series': [
              {'label': 'Awaiting approval', 'value': claimSum('submitted'), 'tone': 'pending'},
              {'label': 'Approved - awaiting payment', 'value': claimSum('approved'), 'tone': 'partial'},
              {'label': 'Rejected', 'value': claimSum('rejected'), 'tone': 'rejected'},
              {'label': 'Paid', 'value': claimSum('paid'), 'tone': 'approved'},
            ],
          },
      ],
    };
  }

  // ---------------------------------------------------------------- requests

  FakeResponse _withRequest(String id, FakeResponse Function(Map<String, dynamic>) f) {
    final r = _requests.where((r) => '${r['id']}' == id).firstOrNull;
    if (r == null) return const FakeResponse(404, {'message': 'Not found.'});
    return f(r);
  }

  /// `pm` / `overall` when [userId] must decide [r] now, else null.
  String? _decisionStep(Map<String, dynamic> r, int userId) {
    if (!_can(userId, 'approve_requests')) return null;
    if (r['requester']['id'] == userId) return null; // separation of duties
    return switch (r['status']) {
      'submitted' => 'pm',
      'pm_approved' => 'overall',
      _ => null,
    };
  }

  bool _canCancel(Map<String, dynamic> r, int userId) =>
      ['draft', 'submitted'].contains(r['status']) && r['requester']['id'] == userId;

  Map<String, dynamic> _requestSummary(Map<String, dynamic> r) => {
        for (final k in const [
          'id', 'request_no', 'version', 'status', 'status_label', 'status_tone', 'project',
          'requester', 'purpose', 'needed_on', 'submitted_at', 'created_at',
        ])
          k: r[k],
        'lines_count': (r['lines'] as List).length,
      };

  Map<String, dynamic> _requestDetail(Map<String, dynamic> r, int userId) {
    final step = _decisionStep(r, userId);
    return {
      ..._requestSummary(r),
      'project_manager': r['project_manager'],
      'lines': [
        for (final l in r['lines'] as List)
          {
            ...(l as Map<String, dynamic>),
            'on_hand': _fmtQty(_totalOnHand(l['item']['id'] as int)),
          },
      ],
      'approvals': r['approvals'],
      'restock': _ops.tracking(r),
      'can': {
        'decide': step != null,
        'decision_step': step,
        'max_qty_field': switch (step) {
          'pm' => 'requested_qty',
          'overall' => 'pm_approved_qty',
          _ => null,
        },
        'cancel': _canCancel(r, userId),
        'issue': _can(userId, 'issue_stock') && ['overall_approved', 'partially_issued'].contains(r['status']),
      },
    };
  }

  FakeResponse _approvals(int userId, Map<String, dynamic> query) {
    var list = _requests.where((r) => _decisionStep(r, userId) != null).toList()
      ..sort((a, b) => (a['submitted_at'] as String? ?? '').compareTo(b['submitted_at'] as String? ?? ''));
    list = _searchRequests(list, query['q']);
    return FakeResponse(200, _paginate(list.map(_requestSummary).toList(), query));
  }

  FakeResponse _requestList(int userId, Map<String, dynamic> query) {
    var list = _requests.where((r) {
      // Engineers see their own requests; managers see everything.
      if (!_can(userId, 'approve_requests')) return r['requester']['id'] == userId;
      return r['status'] != 'draft' || r['requester']['id'] == userId;
    }).toList()
      ..sort((a, b) => (b['created_at'] as String).compareTo(a['created_at'] as String));
    final status = '${query['status'] ?? ''}';
    if (status.isNotEmpty) list = list.where((r) => r['status'] == status).toList();
    final projectId = '${query['project_id'] ?? ''}';
    if (projectId.isNotEmpty) list = list.where((r) => '${r['project']['id']}' == projectId).toList();
    list = _searchRequests(list, query['q']);
    return FakeResponse(200, _paginate(list.map(_requestSummary).toList(), query));
  }

  List<Map<String, dynamic>> _searchRequests(List<Map<String, dynamic>> list, Object? q) {
    final term = '${q ?? ''}'.trim().toLowerCase();
    if (term.isEmpty) return list;
    return list
        .where((r) =>
            '${r['request_no']}'.toLowerCase().contains(term) || '${r['purpose']}'.toLowerCase().contains(term))
        .toList();
  }

  FakeResponse _decideRequest(Map<String, dynamic> r, int userId, Map<String, dynamic> json) {
    if ('${json['version']}' != '${r['version']}') {
      return FakeResponse(409, {
        'message': 'Request ${r['request_no']} was changed (now version ${r['version']}). Reload and try again.',
      });
    }
    final step = _decisionStep(r, userId);
    if (step == null) {
      return FakeResponse(409, {
        'message': 'Request ${r['request_no']} is ${r['status_label']}; this action is not allowed now.',
      });
    }
    final decision = '${json['decision'] ?? ''}';
    if (decision != 'approved' && decision != 'rejected') {
      throw _Validation({'decision': ['The selected decision is invalid.']});
    }
    final reason = '${json['reason'] ?? ''}'.trim();
    if (decision == 'rejected' && reason.isEmpty) {
      throw _Validation({'reason': ['Please give a reason for rejecting.']});
    }
    final qty = json['qty'] is Map ? (json['qty'] as Map).cast<String, dynamic>() : <String, dynamic>{};
    final ceilingField = step == 'pm' ? 'requested_qty' : 'pm_approved_qty';
    final targetField = step == 'pm' ? 'pm_approved_qty' : 'final_approved_qty';
    final approved = <int, String>{};
    if (decision == 'approved') {
      final errors = <String, List<String>>{};
      for (final l in (r['lines'] as List).cast<Map<String, dynamic>>()) {
        final ceiling = Decimal.parse('${l[ceilingField] ?? '0'}');
        final raw = qty['${l['id']}'];
        if (raw == null) {
          approved[l['id'] as int] = _fmtQty(ceiling);
          continue;
        }
        final value = Decimal.tryParse('$raw');
        if (value == null || value < Decimal.zero || value > ceiling) {
          errors['qty.${l['id']}'] = ['Must be between 0 and ${_trim(ceiling)}.'];
        } else {
          approved[l['id'] as int] = _fmtQty(value);
        }
      }
      if (errors.isNotEmpty) throw _Validation(errors);
      if (approved.values.every((v) => Decimal.parse(v) == Decimal.zero)) {
        throw _Validation({'qty': ['Approve at least one line, or reject the request.']});
      }
    }
    for (final l in (r['lines'] as List).cast<Map<String, dynamic>>()) {
      if (decision == 'approved') l[targetField] = approved[l['id']];
    }
    final approver = {'id': userId, 'name': _users[userId]!['name']};
    (r['approvals'] as List).add({
      'step': step,
      'version': r['version'],
      'decision': decision,
      'reason': reason.isEmpty ? null : reason,
      'approver': approver,
      'was_substitute': false,
      'decided_at': _iso(DateTime.now()),
    });
    _setStatus(
      r,
      switch ((step, decision)) {
        ('pm', 'approved') => 'pm_approved',
        ('pm', _) => 'pm_rejected',
        (_, 'approved') => 'overall_approved',
        _ => 'overall_rejected',
      },
    );
    return FakeResponse(200, {'data': _requestDetail(r, userId)});
  }

  FakeResponse _cancelRequest(Map<String, dynamic> r, int userId) {
    if (!_canCancel(r, userId)) {
      return FakeResponse(409, {
        'message': 'Request ${r['request_no']} is ${r['status_label']}; this action is not allowed now.',
      });
    }
    _setStatus(r, 'cancelled');
    return FakeResponse(200, {'data': _requestDetail(r, userId)});
  }

  FakeResponse _createRequest(int userId, Map<String, dynamic> json) {
    if (!_can(userId, 'create_request')) {
      return const FakeResponse(403, {'message': 'You may not raise requests.', 'code': 'forbidden'});
    }
    final errors = <String, List<String>>{};
    final project = _projects.where((p) => '${p['id']}' == '${json['project_id']}').firstOrNull;
    if (project == null) errors['project_id'] = ['Please choose a project.'];
    final purpose = '${json['purpose'] ?? ''}'.trim();
    if (purpose.isEmpty) errors['purpose'] = ['The purpose field is required.'];
    final neededOn = '${json['needed_on'] ?? ''}';
    if (DateTime.tryParse(neededOn) == null) errors['needed_on'] = ['Please choose the date needed.'];
    final lines = json['lines'] is List ? (json['lines'] as List) : const [];
    if (lines.isEmpty) errors['lines'] = ['Add at least one item.'];
    final newLines = <Map<String, dynamic>>[];
    for (var i = 0; i < lines.length; i++) {
      final l = lines[i] is Map ? (lines[i] as Map).cast<String, dynamic>() : <String, dynamic>{};
      final item = _items.where((it) => '${it['id']}' == '${l['item_id']}').firstOrNull;
      if (item == null) errors['lines.$i.item_id'] = ['Choose an item.'];
      final q = Decimal.tryParse('${l['requested_qty'] ?? ''}');
      if (q == null || q <= Decimal.zero) errors['lines.$i.requested_qty'] = ['Quantity must be more than 0.'];
      if (item != null && q != null) {
        newLines.add({
          'id': _nextLineId++,
          'item': {'id': item['id'], 'sku': item['sku'], 'name': item['name'], 'unit': item['unit']},
          'requested_qty': _fmtQty(q),
          'pm_approved_qty': null,
          'final_approved_qty': null,
          'issued_qty': '0.000',
          'notes': (l['notes'] as String?)?.trim().isEmpty ?? true ? null : l['notes'],
        });
      }
    }
    if (errors.isNotEmpty) throw _Validation(errors);
    final now = DateTime.now();
    final id = _nextRequestId++;
    final r = <String, dynamic>{
      'id': id,
      'request_no': 'MR-${now.year}-${id.toString().padLeft(4, '0')}',
      'version': 1,
      'project': project,
      'requester': {'id': userId, 'name': _users[userId]!['name']},
      'project_manager': {'id': 3, 'name': 'Brian Okello'},
      'purpose': purpose,
      'needed_on': neededOn,
      'submitted_at': json['submit'] == true ? _iso(now) : null,
      'created_at': _iso(now),
      'lines': newLines,
      'approvals': <Map<String, dynamic>>[],
    };
    _setStatus(r, json['submit'] == true ? 'submitted' : 'draft');
    _requests.add(r);
    return FakeResponse(201, {'data': _requestDetail(r, userId)});
  }

  static const _statusMeta = {
    'draft': ('Draft', 'muted'),
    'submitted': ('Awaiting PM', 'pending'),
    'pm_approved': ('Awaiting final approval', 'pending'),
    'pm_rejected': ('Rejected by PM', 'rejected'),
    'overall_approved': ('Approved', 'approved'),
    'overall_rejected': ('Rejected', 'rejected'),
    'partially_issued': ('Partially issued', 'partial'),
    'fully_issued': ('Issued', 'approved'),
    'cancelled': ('Cancelled', 'muted'),
  };

  void _setStatus(Map<String, dynamic> r, String status) {
    r['status'] = status;
    r['status_label'] = _statusMeta[status]!.$1;
    r['status_tone'] = _statusMeta[status]!.$2;
  }

  // ---------------------------------------------------------------- stock

  Decimal _totalOnHand(int itemId) =>
      (_balances[itemId] ?? const {}).values.fold(Decimal.zero, (a, b) => a + b);

  bool _isLow(Map<String, dynamic> item, int? storeId) {
    final onHand = storeId == null ? _totalOnHand(item['id'] as int) : (_balances[item['id']]?[storeId] ?? Decimal.zero);
    return onHand <= Decimal.parse(item['min_level'] as String);
  }

  bool _isOut(Map<String, dynamic> item, int? storeId) {
    final onHand = storeId == null ? _totalOnHand(item['id'] as int) : (_balances[item['id']]?[storeId] ?? Decimal.zero);
    return item['is_active'] == true && onHand <= Decimal.zero;
  }

  Map<String, dynamic> _itemJson(Map<String, dynamic> item, int userId, int? storeId) {
    final onHand = storeId == null ? _totalOnHand(item['id'] as int) : (_balances[item['id']]?[storeId] ?? Decimal.zero);
    return {
      'id': item['id'],
      'sku': item['sku'],
      'name': item['name'],
      'category': item['category'],
      'unit': item['unit'],
      'on_hand': _fmtQty(onHand),
      'min_level': item['min_level'],
      'low': _isLow(item, storeId),
      'out_of_stock': _isOut(item, storeId),
      'is_active': item['is_active'],
      if (_can(userId, 'view_stock_value')) 'avg_cost': item['avg_cost'],
    };
  }

  FakeResponse _itemList(int userId, Map<String, dynamic> query) {
    final storeId = int.tryParse('${query['store_id'] ?? ''}');
    final term = '${query['q'] ?? ''}'.trim().toLowerCase();
    final code = '${query['code'] ?? ''}'.trim().toLowerCase();
    var list = _items.where((i) {
      // Scanned code: the SKU (fake items have no product barcode).
      if (code.isNotEmpty && '${i['sku']}'.toLowerCase() != code) return false;
      if (term.isNotEmpty &&
          !'${i['sku']}'.toLowerCase().contains(term) &&
          !'${i['name']}'.toLowerCase().contains(term)) {
        return false;
      }
      if ('${query['low'] ?? ''}' == '1' && !_isLow(i, storeId)) return false;
      if ('${query['out'] ?? ''}' == '1' && !_isOut(i, storeId)) return false;
      if ('${query['in_stock'] ?? ''}' == '1' && _isOut(i, storeId)) return false;
      if ('${query['active'] ?? ''}' == '1' && i['is_active'] != true) return false;
      return true;
    }).toList()
      ..sort((a, b) => '${a['name']}'.compareTo('${b['name']}'));
    return FakeResponse(200, _paginate(list.map((i) => _itemJson(i, userId, storeId)).toList(), query));
  }

  FakeResponse _itemDetail(int userId, String id) {
    final item = _items.where((i) => '${i['id']}' == id).firstOrNull;
    if (item == null) return const FakeResponse(404, {'message': 'Not found.'});
    return FakeResponse(200, {
      'data': {
        ..._itemJson(item, userId, null),
        'balances': [
          for (final s in _stores)
            {'store': s, 'on_hand': _fmtQty(_balances[item['id']]?[s['id']] ?? Decimal.zero)},
        ],
      },
    });
  }

  // ---------------------------------------------------------------- claims

  bool _claimVisible(Map<String, dynamic> c, int userId) =>
      _can(userId, 'decide_claims') || c['claimant']['id'] == userId;

  FakeResponse _withClaim(String id, int userId, FakeResponse Function(Map<String, dynamic>) f) {
    final c = _claims.where((c) => '${c['id']}' == id && _claimVisible(c, userId)).firstOrNull;
    if (c == null) return const FakeResponse(404, {'message': 'Not found.'});
    return f(c);
  }

  Map<String, dynamic> _claimJson(Map<String, dynamic> c, int userId) {
    final mine = c['claimant']['id'] == userId;
    return {
      for (final e in c.entries)
        if (!e.key.startsWith('_')) e.key: e.value,
      'receipt_url': c['has_receipt'] == true ? '$baseUrl/claims/${c['id']}/receipt' : null,
      'can': {
        'decide': _can(userId, 'decide_claims') && !mine && c['status'] == 'submitted',
        'edit': mine && c['status'] == 'rejected',
        'delete': mine && c['status'] == 'submitted',
      },
    };
  }

  FakeResponse _claimList(int userId, Map<String, dynamic> query) {
    var list = _claims.where((c) => _claimVisible(c, userId)).toList()
      ..sort((a, b) => (b['updated_at'] as String).compareTo(a['updated_at'] as String));
    final status = '${query['status'] ?? ''}';
    if (status.isNotEmpty) list = list.where((c) => c['status'] == status).toList();
    final term = '${query['q'] ?? ''}'.trim().toLowerCase();
    if (term.isNotEmpty) {
      list = list
          .where((c) =>
              '${c['claim_no']}'.toLowerCase().contains(term) || '${c['description']}'.toLowerCase().contains(term))
          .toList();
    }
    return FakeResponse(200, _paginate(list.map((c) => _claimJson(c, userId)).toList(), query));
  }

  FakeResponse _decideClaim(Map<String, dynamic> c, int userId, Map<String, dynamic> json) {
    if ('${json['seen_at'] ?? ''}' != c['updated_at']) {
      return FakeResponse(409, {'message': 'Claim ${c['claim_no']} was edited since you opened it. Reload and try again.'});
    }
    if (!(_claimJson(c, userId)['can'] as Map)['decide']) {
      return FakeResponse(409, {'message': 'Claim ${c['claim_no']} is ${c['status_label']}; this action is not allowed now.'});
    }
    final decision = '${json['decision'] ?? ''}';
    final reason = '${json['reason'] ?? ''}'.trim();
    if (decision != 'approved' && decision != 'rejected') {
      throw _Validation({'decision': ['The selected decision is invalid.']});
    }
    if (decision == 'rejected' && reason.isEmpty) {
      throw _Validation({'reason': ['Please give a reason for rejecting.']});
    }
    _setClaimStatus(c, decision);
    c['decision_reason'] = reason.isEmpty ? null : reason;
    c['updated_at'] = _iso(DateTime.now());
    return FakeResponse(200, {'data': _claimJson(c, userId)});
  }

  FakeResponse _createClaim(int userId, Map<String, String> fields, Map<String, FakeUpload> files) {
    if (!_can(userId, 'submit_claim')) {
      return const FakeResponse(403, {'message': 'You may not submit claims.', 'code': 'forbidden'});
    }
    final errors = <String, List<String>>{};
    final project = _projects.where((p) => '${p['id']}' == fields['project_id']).firstOrNull;
    if (project == null) errors['project_id'] = ['Please choose a project.'];
    final category = _categories.where((p) => '${p['id']}' == fields['category_id']).firstOrNull;
    if (category == null) errors['category_id'] = ['Please choose a category.'];
    final costCode = _costCodes.where((p) => '${p['id']}' == fields['cost_code_id']).firstOrNull;
    if (DateTime.tryParse(fields['incurred_on'] ?? '') == null) errors['incurred_on'] = ['Please choose the date.'];
    final amount = Decimal.tryParse(fields['amount'] ?? '');
    if (amount == null || amount <= Decimal.zero) errors['amount'] = ['The amount must be more than 0.'];
    if ((fields['description'] ?? '').trim().isEmpty) errors['description'] = ['The description field is required.'];
    final receipt = files['receipt'];
    if (receipt != null) {
      final ext = receipt.filename.split('.').last.toLowerCase();
      if (!['pdf', 'jpg', 'jpeg', 'png'].contains(ext)) {
        errors['receipt'] = ['The receipt must be a file of type: pdf, jpg, png.'];
      } else if (receipt.length > 4 * 1024 * 1024) {
        errors['receipt'] = ['The receipt must not be greater than 4096 kilobytes.'];
      }
    }
    if (errors.isNotEmpty) throw _Validation(errors);
    final now = DateTime.now();
    final id = _nextClaimId++;
    final c = <String, dynamic>{
      'id': id,
      'claim_no': 'CLM-${now.year}-${id.toString().padLeft(4, '0')}',
      'project': project,
      'claimant': {'id': userId, 'name': _users[userId]!['name']},
      'category': category,
      'cost_code': costCode,
      'incurred_on': fields['incurred_on'],
      'amount': amount!.toStringAsFixed(2),
      'description': fields['description']!.trim(),
      'has_receipt': receipt != null,
      'decision_reason': null,
      'updated_at': _iso(now),
      '_receipt_pdf': receipt?.filename.toLowerCase().endsWith('.pdf') ?? false,
    };
    _setClaimStatus(c, 'submitted');
    _claims.add(c);
    return FakeResponse(201, {'data': _claimJson(c, userId)});
  }

  FakeResponse _receipt(Map<String, dynamic> c) {
    if (c['has_receipt'] != true) return const FakeResponse(404, {'message': 'Not found.'});
    if (c['_receipt_pdf'] == true) {
      return FakeResponse(200, null, 'application/pdf', utf8.encode(_samplePdf));
    }
    return FakeResponse(200, null, 'image/png', base64Decode(_samplePng));
  }

  static const _claimMeta = {
    'submitted': ('Awaiting approval', 'pending'),
    'approved': ('Approved', 'approved'),
    'rejected': ('Rejected', 'rejected'),
    'paid': ('Paid', 'muted'),
  };

  void _setClaimStatus(Map<String, dynamic> c, String status) {
    c['status'] = status;
    c['status_label'] = _claimMeta[status]!.$1;
    c['status_tone'] = _claimMeta[status]!.$2;
  }

  // ---------------------------------------------------------------- notifications

  FakeResponse _notificationList(int userId, Map<String, dynamic> query) {
    var list = _notifications.where((n) => n['user_id'] == userId).toList()
      ..sort((a, b) => (b['created_at'] as String).compareTo(a['created_at'] as String));
    if ('${query['unread'] ?? ''}' == '1') list = list.where((n) => n['read'] != true).toList();
    return FakeResponse(200, _paginate([
      for (final n in list)
        {for (final e in n.entries) if (e.key != 'user_id') e.key: e.value},
    ], query));
  }

  // ---------------------------------------------------------------- users (admin)

  static const _roles = {
    'admin': 'Owner / Admin',
    'overall_manager': 'Overall Manager',
    'project_manager': 'Project Manager',
    'storekeeper': 'Storekeeper',
    'staff': 'Staff',
    'accountant': 'Accountant',
    'procurement': 'Procurement Officer',
    'auditor': 'Auditor (read-only)',
    'site_engineer': 'Site Engineer',
  };

  FakeResponse _admin(int userId, FakeResponse Function() f) =>
      _can(userId, 'manage_users') ? f() : const FakeResponse(403, {'message': 'This action is unauthorized.'});

  FakeResponse _withAccount(String id, FakeResponse Function(Map<String, dynamic>) f) {
    final u = _users[int.tryParse(id)];
    return u == null ? const FakeResponse(404, {'message': 'Not found.'}) : f(u);
  }

  Map<String, dynamic> _accountJson(Map<String, dynamic> u, {bool withProjects = false}) {
    final ids = _userProjects[u['id']] ?? const <int>{};
    return {
      'id': u['id'],
      'name': u['name'],
      'email': u['email'],
      'phone': u['phone'],
      'role': u['role'],
      'role_label': u['role_label'],
      'profile_label': _roles[u['role']] ?? u['role_label'],
      'custom_role_id': null,
      'is_active': u['is_active'],
      'must_change_password': u['must_change_password'],
      'projects_count': ids.length,
      if (withProjects) 'projects': _projects.where((p) => ids.contains(p['id'])).toList(),
    };
  }

  FakeResponse _userList(Map<String, dynamic> query) {
    var list = _users.values.toList()..sort((a, b) => '${a['name']}'.compareTo('${b['name']}'));
    final status = '${query['status'] ?? ''}';
    if (status == 'active') list = list.where((u) => u['is_active'] == true).toList();
    if (status == 'inactive') list = list.where((u) => u['is_active'] != true).toList();
    final term = '${query['q'] ?? ''}'.trim().toLowerCase();
    if (term.isNotEmpty) {
      list = list
          .where((u) => ['name', 'email', 'phone'].any((k) => '${u[k] ?? ''}'.toLowerCase().contains(term)))
          .toList();
    }
    return FakeResponse(200, _paginate(list.map(_accountJson).toList(), query));
  }

  Map<String, dynamic> _userOptions() => {
        'roles': [for (final e in _roles.entries) {'value': e.key, 'label': e.value}],
        'custom_roles': const <Object>[],
        'projects': [for (final p in _projects) {...p, 'status': 'active'}],
        'stats': {
          'total': _users.length,
          'active': _users.values.where((u) => u['is_active'] == true).length,
          'inactive': _users.values.where((u) => u['is_active'] != true).length,
        },
      };

  FakeResponse _saveUser(int actorId, Map<String, dynamic>? existing, Map<String, dynamic> json) {
    final name = '${json['name'] ?? ''}'.trim();
    final email = '${json['email'] ?? ''}'.trim().toLowerCase();
    final role = '${json['role'] ?? ''}';
    final active = json['is_active'] == true;
    final password = '${json['password'] ?? ''}';
    final projectIds = {for (final v in (json['project_ids'] as List? ?? const [])) int.tryParse('$v') ?? 0}..remove(0);
    final errors = <String, List<String>>{};
    if (name.isEmpty) errors['name'] = ['The name field is required.'];
    if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(email)) {
      errors['email'] = ['The email field must be a valid email address.'];
    } else if (_users.values.any((u) => u['email'] == email && u['id'] != existing?['id'])) {
      errors['email'] = ['The email has already been taken.'];
    }
    if (!_roles.containsKey(role)) errors['role'] = ['The selected role is invalid.'];
    if (password.isNotEmpty && (password.length < 8 || !RegExp(r'\d').hasMatch(password))) {
      errors['password'] = ['The password field must be at least 8 characters and contain a number.'];
    }
    if (existing != null && existing['id'] == actorId && (!active || role != existing['role'])) {
      errors['role'] = ['You cannot deactivate or demote your own admin account.'];
    }
    if (existing == null && role == 'staff' && projectIds.isEmpty) {
      errors['project_ids'] = [
        'Assign the new staff member to at least one project, otherwise they cannot see or request anything.',
      ];
    }
    if (errors.isNotEmpty) throw _Validation(errors);

    final reset = password.isNotEmpty || json['reset_password'] == true;
    final Map<String, dynamic> u;
    if (existing == null) {
      final id = _users.keys.fold(0, max) + 1;
      u = {
        'id': id,
        'must_change_password': true,
        'currency': 'UGX',
        'currency_decimals': 0,
        'company_name': 'Archways Holdings',
        'app_subtitle': 'Projects Management',
        'can': const {'create_request': true, 'submit_claim': true, 'view_claims': true},
      };
      _users[id] = u;
    } else {
      u = existing;
    }
    final phone = '${json['phone'] ?? ''}'.trim();
    u
      ..['name'] = name
      ..['email'] = email
      ..['phone'] = phone.isEmpty ? null : phone
      ..['role'] = role
      ..['role_label'] = _roles[role]
      ..['is_active'] = active;
    if (existing == null || reset) {
      u['must_change_password'] = true;
      _passwords[u['id'] as int] = password.isNotEmpty ? password : 'Temp${Random().nextInt(900000) + 100000}';
    }
    _userProjects[u['id'] as int] = projectIds;
    return FakeResponse(existing == null ? 201 : 200, {
      'data': _accountJson(u, withProjects: true),
      'credentials_emailed': existing == null || reset ? true : null,
      'temporary_password': null,
    });
  }

  // ---------------------------------------------------------------- feedback

  static const _feedbackCategories = {
    'bug': 'Problem / bug',
    'suggestion': 'Suggestion',
    'question': 'Question',
    'praise': 'Praise',
    'other': 'Other',
  };
  static const _feedbackStatuses = {'new': 'New', 'in_review': 'In review', 'resolved': 'Resolved', 'closed': 'Closed'};
  static const _feedbackTones = {'new': 'pending', 'in_review': 'partial', 'resolved': 'approved', 'closed': 'muted'};

  bool _feedbackVisible(Map<String, dynamic> f, int userId) => f['user_id'] == userId || _can(userId, 'manage_feedback');

  FakeResponse _withFeedback(String id, int userId, FakeResponse Function(Map<String, dynamic>) f) {
    final item = _feedback.where((x) => '${x['id']}' == id).firstOrNull;
    if (item == null) return const FakeResponse(404, {'message': 'Not found.'});
    if (!_feedbackVisible(item, userId)) return const FakeResponse(403, {'message': 'This action is unauthorized.'});
    return f(item);
  }

  Map<String, dynamic>? _person(Object? id) {
    final u = id is int ? _users[id] : null;
    return u == null ? null : {'id': u['id'], 'name': u['name']};
  }

  Map<String, dynamic> _feedbackJson(Map<String, dynamic> f, int viewerId) {
    final manage = _can(viewerId, 'manage_feedback');
    return {
      'id': f['id'],
      'reference': 'FB-${'${f['id']}'.padLeft(5, '0')}',
      'category': f['category'],
      'category_label': _feedbackCategories[f['category']],
      'subject': f['subject'],
      'message': f['message'],
      'rating': f['rating'],
      'source': f['source'],
      'app_version': manage ? f['app_version'] : null,
      'device': manage ? f['device'] : null,
      'status': f['status'],
      'status_label': _feedbackStatuses[f['status']],
      'status_tone': _feedbackTones[f['status']],
      'user': _person(f['user_id']),
      'response': f['response'],
      'responder': _person(f['responded_by']),
      'responded_at': f['responded_at'],
      'created_at': f['created_at'],
      'updated_at': f['updated_at'],
      'can_respond': manage,
    };
  }

  FakeResponse _feedbackList(int userId, Map<String, dynamic> query) {
    var list = _feedback.where((f) => _feedbackVisible(f, userId)).toList()
      ..sort((a, b) => (b['id'] as int).compareTo(a['id'] as int));
    if ('${query['scope'] ?? ''}' == 'mine') list = list.where((f) => f['user_id'] == userId).toList();
    final status = '${query['status'] ?? ''}';
    if (status.isNotEmpty) list = list.where((f) => f['status'] == status).toList();
    final term = '${query['q'] ?? ''}'.trim().toLowerCase();
    if (term.isNotEmpty) {
      list = list
          .where((f) => '${f['subject']}'.toLowerCase().contains(term) || '${f['message']}'.toLowerCase().contains(term))
          .toList();
    }
    return FakeResponse(200, _paginate(list.map((f) => _feedbackJson(f, userId)).toList(), query));
  }

  FakeResponse _sendFeedback(int userId, Map<String, dynamic> json) {
    final category = '${json['category'] ?? ''}';
    final subject = '${json['subject'] ?? ''}'.trim();
    final message = '${json['message'] ?? ''}'.trim();
    final rating = json['rating'] == null ? null : int.tryParse('${json['rating']}');
    final errors = <String, List<String>>{};
    if (!_feedbackCategories.containsKey(category)) errors['category'] = ['The selected category is invalid.'];
    if (subject.isEmpty) errors['subject'] = ['The subject field is required.'];
    if (message.isEmpty) errors['message'] = ['The message field is required.'];
    if (rating != null && (rating < 1 || rating > 5)) errors['rating'] = ['The rating field must be between 1 and 5.'];
    if (errors.isNotEmpty) throw _Validation(errors);
    final now = _iso(DateTime.now());
    final f = <String, dynamic>{
      'id': _nextFeedbackId++,
      'user_id': userId,
      'category': category,
      'subject': subject,
      'message': message,
      'rating': rating,
      'source': 'mobile',
      'app_version': json['app_version'],
      'device': json['device'],
      'status': 'new',
      'response': null,
      'responded_by': null,
      'responded_at': null,
      'created_at': now,
      'updated_at': now,
    };
    _feedback.add(f);
    return FakeResponse(201, {'data': _feedbackJson(f, userId)});
  }

  FakeResponse _respondFeedback(Map<String, dynamic> f, int userId, Map<String, dynamic> json) {
    final status = '${json['status'] ?? ''}';
    if (!_feedbackStatuses.containsKey(status)) {
      throw _Validation({
        'status': ['The selected status is invalid.'],
      });
    }
    final response = '${json['response'] ?? ''}'.trim();
    final now = _iso(DateTime.now());
    f['status'] = status;
    if (response.isNotEmpty && response != f['response']) {
      f
        ..['response'] = response
        ..['responded_by'] = userId
        ..['responded_at'] = now;
    }
    f['updated_at'] = now;
    return FakeResponse(200, {'data': _feedbackJson(f, userId)});
  }

  // ---------------------------------------------------------------- helpers

  Map<String, dynamic> _paginate(List<Map<String, dynamic>> all, Map<String, dynamic> query) {
    final perPage = (int.tryParse('${query['per_page'] ?? ''}') ?? 20).clamp(1, 50);
    final lastPage = max(1, (all.length / perPage).ceil());
    final page = (int.tryParse('${query['page'] ?? ''}') ?? 1).clamp(1, 1 << 30);
    final start = (page - 1) * perPage;
    final slice = start >= all.length ? <Map<String, dynamic>>[] : all.sublist(start, min(all.length, start + perPage));
    return {
      'data': slice,
      'meta': {'current_page': page, 'last_page': lastPage, 'per_page': perPage, 'total': all.length},
    };
  }

  static String _fmtQty(Decimal d) => d.toStringAsFixed(3);
  static String _trim(Decimal d) => d.toString();

  /// ISO 8601 with a fixed +03:00 offset, like the server (Africa/Kampala).
  static String _iso(DateTime t) {
    final eat = t.toUtc().add(const Duration(hours: 3));
    String two(int v) => v.toString().padLeft(2, '0');
    return '${eat.year}-${two(eat.month)}-${two(eat.day)}T${two(eat.hour)}:${two(eat.minute)}:${two(eat.second)}+03:00';
  }

  static String _ymd(DateTime t) =>
      '${t.year}-${t.month.toString().padLeft(2, '0')}-${t.day.toString().padLeft(2, '0')}';

  // ---------------------------------------------------------------- seed data

  void _seed() {
    Map<String, dynamic> user(int id, String name, String email, String role, String label, Map<String, bool> can,
            {bool mustChange = false}) =>
        {
          'id': id,
          'name': name,
          'email': email,
          'phone': '+256 700 000 ${id.toString().padLeft(3, '0')}',
          'role': role,
          'role_label': label,
          'must_change_password': mustChange,
          'currency': 'UGX',
          'currency_decimals': 0,
          'company_name': 'Archways Holdings',
          'app_subtitle': 'Projects Management',
          'can': can,
          'is_active': true,
        };
    const pmCan = {
      'approve_requests': true,
      'create_request': true,
      'submit_claim': true,
      'decide_claims': true,
      'view_stock_value': true,
      'view_claims': true,
      'manage_users': true,
      'manage_feedback': true,
      // Store operations: the demo manager can try every Store screen.
      'issue_stock': true,
      'view_issues': true,
      'manage_stock': true,
      'view_receipts': true,
      'view_transfers': true,
      'create_transfer': true,
      'view_returns': true,
      'view_purchasing': true,
      'decide_purchasing': true,
      'view_equipment': true,
      'register_equipment': true,
      'view_site_reports': true,
      'create_site_report': true,
    };
    _users[3] = user(3, 'Brian Okello', 'brian@kemmy.test', 'project_manager', 'Project Manager', pmCan);
    _users[5] = user(5, 'Jane Akello', 'engineer@kemmy.test', 'site_engineer', 'Site Engineer', const {
      'approve_requests': false,
      'create_request': true,
      'submit_claim': true,
      'decide_claims': false,
      'view_stock_value': false,
      'view_claims': true,
      'view_issues': true,
      'view_site_reports': true,
      'create_site_report': true,
    });
    _users[8] = user(8, 'Peter Ssemwogerere', 'peter@kemmy.test', 'site_engineer', 'Site Engineer', const {});
    _users[9] = user(9, 'Grace Nansubuga', 'new@kemmy.test', 'project_manager', 'Project Manager', pmCan,
        mustChange: true);
    for (final id in _users.keys) {
      _passwords[id] = password;
    }

    _projects.addAll([
      {'id': 1, 'code': 'PRJ-001', 'name': 'Kira Road Apartments'},
      {'id': 2, 'code': 'PRJ-002', 'name': 'Ntinda Office Block'},
      {'id': 3, 'code': 'PRJ-003', 'name': 'Mukono Warehouse'},
    ]);
    _equipment.addAll([
      {'id': 1, 'asset_no': 'EQ-0001', 'name': 'Concrete mixer 350L', 'category': 'Plant', 'serial_no': 'MX-7781', 'status': 'available', 'condition': 'good', 'history': <Map<String, dynamic>>[]},
      {
        'id': 2, 'asset_no': 'EQ-0002', 'name': 'Poker vibrator', 'category': 'Plant', 'status': 'checked_out', 'condition': 'good',
        'project_id': 1, 'holder': 'Okello (subcontractor)', 'due_on': _ymd(DateTime.now().subtract(const Duration(days: 3))),
        'history': <Map<String, dynamic>>[],
      },
    ]);
    _stores.addAll([
      {'id': 1, 'code': 'MAIN', 'name': 'Main Store'},
      {'id': 2, 'code': 'KIRA', 'name': 'Kira Site Store'},
    ]);
    _categories.addAll([
      {'id': 1, 'name': 'Transport'},
      {'id': 2, 'name': 'Meals & allowances'},
      {'id': 3, 'name': 'Small purchases'},
      {'id': 4, 'name': 'Equipment hire'},
    ]);
    _costCodes.addAll([
      {'id': 1, 'code': '01-100', 'name': 'Site preliminaries'},
      {'id': 2, 'code': '03-300', 'name': 'Concrete works'},
      {'id': 3, 'code': '05-500', 'name': 'Finishes'},
    ]);

    const items = [
      ('CEM-425', 'Cement 42.5R', 'Cement & aggregates', 'bag', '20.000', '32000.00'),
      ('CEM-325', 'Cement 32.5N', 'Cement & aggregates', 'bag', '20.000', '29500.00'),
      ('SND-PLS', 'Plaster sand', 'Cement & aggregates', 'tonne', '5.000', '45000.00'),
      ('AGG-20', 'Aggregate 20mm', 'Cement & aggregates', 'tonne', '5.000', '68000.00'),
      ('REB-Y12', 'Rebar Y12 (12 m)', 'Steel', 'length', '50.000', '41000.00'),
      ('REB-Y16', 'Rebar Y16 (12 m)', 'Steel', 'length', '40.000', '72500.00'),
      ('REB-Y10', 'Rebar Y10 (12 m)', 'Steel', 'length', '50.000', '28500.00'),
      ('BND-WIR', 'Binding wire', 'Steel', 'kg', '25.000', '7500.00'),
      ('BRK-STD', 'Burnt clay bricks', 'Masonry', 'piece', '2000.000', '350.00'),
      ('BLK-150', 'Concrete block 150mm', 'Masonry', 'piece', '500.000', '2800.00'),
      ('TMB-2X4', 'Timber 2x4 (14 ft)', 'Timber', 'piece', '60.000', '18000.00'),
      ('PLY-18', 'Plywood 18mm', 'Timber', 'sheet', '20.000', '95000.00'),
      ('NAI-4IN', 'Nails 4 inch', 'Fixings', 'kg', '20.000', '8500.00'),
      ('NAI-3IN', 'Nails 3 inch', 'Fixings', 'kg', '20.000', '8500.00'),
      ('PVC-110', 'PVC pipe 110mm', 'Plumbing', 'length', '15.000', '54000.00'),
      ('PPR-25', 'PPR pipe 25mm', 'Plumbing', 'length', '30.000', '16500.00'),
      ('CBL-2.5', 'Cable 2.5mm² (100 m)', 'Electrical', 'roll', '5.000', '185000.00'),
      ('CBL-1.5', 'Cable 1.5mm² (100 m)', 'Electrical', 'roll', '5.000', '125000.00'),
      ('PNT-WHT', 'Emulsion paint white (20 L)', 'Finishes', 'bucket', '10.000', '165000.00'),
      ('TIL-600', 'Floor tile 600x600', 'Finishes', 'm²', '50.000', '38500.00'),
      ('IRS-G28', 'Iron sheet G28', 'Roofing', 'sheet', '100.000', '36000.00'),
      ('DPC-ROL', 'DPC membrane roll', 'Waterproofing', 'roll', '4.000', '98000.00'),
      ('GLV-HVY', 'Gloves heavy duty', 'Safety', 'pair', '30.000', '6500.00'),
      ('HLM-STD', 'Safety helmet', 'Safety', 'piece', '10.000', '22000.00'),
      ('OLD-LIME', 'Hydrated lime (discontinued)', 'Cement & aggregates', 'bag', '0.000', '18000.00'),
    ];
    final rnd = Random(42);
    for (var i = 0; i < items.length; i++) {
      final (sku, name, cat, unit, min, cost) = items[i];
      final id = i + 1;
      _items.add({
        'id': id,
        'sku': sku,
        'name': name,
        'category': cat,
        'unit': unit,
        'min_level': min,
        'is_active': !sku.startsWith('OLD'),
        'avg_cost': cost,
      });
      final minD = Decimal.parse(min);
      // Every fourth item is low in total; the rest comfortably stocked.
      final factor = i % 4 == 1 ? 0.4 : 1.5 + rnd.nextDouble() * 4;
      final main = Decimal.parse(((double.parse(min) * factor).round()).toString());
      final site = Decimal.parse(((double.parse(min) * factor * 0.3).round()).toString());
      _balances[id] = {1: main, 2: i % 3 == 0 ? site : Decimal.zero};
      if (minD == Decimal.zero) _balances[id] = {1: Decimal.parse('12.5'), 2: Decimal.zero};
      // A few active items are completely out of stock.
      if (i % 7 == 5) _balances[id] = {1: Decimal.zero, 2: Decimal.zero};
    }

    const purposes = [
      'Slab casting, 2nd floor',
      'Column reinforcement block B',
      'Blockwork ground floor',
      'Roofing phase 1',
      'Plumbing first fix',
      'Electrical conduits',
      'Formwork for staircase',
      'Plastering internal walls',
      'Foundation footings',
      'Site safety top-up',
    ];
    const statuses = [
      'submitted', 'submitted', 'pm_approved', 'submitted', 'overall_approved', 'draft',
      'partially_issued', 'pm_rejected', 'fully_issued', 'pm_approved', 'cancelled', 'overall_rejected',
    ];
    final requesters = [
      {'id': 5, 'name': 'Jane Akello'},
      {'id': 8, 'name': 'Peter Ssemwogerere'},
      {'id': 3, 'name': 'Brian Okello'},
    ];
    for (var i = 0; i < 32; i++) {
      final id = _nextRequestId++;
      final status = statuses[i % statuses.length];
      final created = _now.subtract(Duration(days: 32 - i, hours: rnd.nextInt(8)));
      // Keep requests waiting for the PM persona away from their own requests.
      var requester = requesters[i % requesters.length];
      if (['submitted', 'pm_approved'].contains(status) && requester['id'] == 3) requester = requesters[0];
      if (status == 'draft') requester = requesters[i % 2 == 0 ? 0 : 2];
      final lineCount = 1 + rnd.nextInt(4);
      final lines = <Map<String, dynamic>>[];
      final used = <int>{};
      for (var j = 0; j < lineCount; j++) {
        var itemIdx = rnd.nextInt(items.length - 1);
        while (used.contains(itemIdx)) {
          itemIdx = (itemIdx + 1) % (items.length - 1);
        }
        used.add(itemIdx);
        final item = _items[itemIdx];
        final requested = Decimal.fromInt(5 + rnd.nextInt(60));
        final pmApproved = ['pm_approved', 'overall_approved', 'partially_issued', 'fully_issued', 'overall_rejected']
                .contains(status)
            ? (j == 0 && requested > Decimal.fromInt(10) ? requested - Decimal.fromInt(5) : requested)
            : null;
        final finalApproved = ['overall_approved', 'partially_issued', 'fully_issued'].contains(status) ? pmApproved : null;
        final issued = switch (status) {
          'fully_issued' => finalApproved,
          'partially_issued' => j == 0 ? finalApproved : Decimal.zero,
          _ => Decimal.zero,
        };
        lines.add({
          'id': _nextLineId++,
          'item': {'id': item['id'], 'sku': item['sku'], 'name': item['name'], 'unit': item['unit']},
          'requested_qty': _fmtQty(requested),
          'pm_approved_qty': pmApproved == null ? null : _fmtQty(pmApproved),
          'final_approved_qty': finalApproved == null ? null : _fmtQty(finalApproved),
          'issued_qty': _fmtQty(issued ?? Decimal.zero),
          'notes': j == 1 ? 'Deliver to block B' : null,
        });
      }
      final approvals = <Map<String, dynamic>>[];
      final pm = {'id': 3, 'name': 'Brian Okello'};
      final director = {'id': 1, 'name': 'Kenneth Waks'};
      String at(int h) => _iso(created.add(Duration(hours: h)));
      if (status != 'draft' && status != 'submitted' && status != 'cancelled') {
        approvals.add({
          'step': 'pm',
          'version': 1,
          'decision': status == 'pm_rejected' ? 'rejected' : 'approved',
          'reason': status == 'pm_rejected' ? 'Quantities exceed the BOQ for this stage.' : null,
          'approver': pm,
          'was_substitute': false,
          'decided_at': at(5),
        });
      }
      if (['overall_approved', 'partially_issued', 'fully_issued', 'overall_rejected'].contains(status)) {
        approvals.add({
          'step': 'overall',
          'version': 1,
          'decision': status == 'overall_rejected' ? 'rejected' : 'approved',
          'reason': status == 'overall_rejected' ? 'Budget for this phase is exhausted.' : null,
          'approver': director,
          'was_substitute': i % 5 == 0,
          'decided_at': at(20),
        });
      }
      final project = _projects[i % _projects.length];
      final r = <String, dynamic>{
        'id': id,
        'request_no': 'MR-${created.year}-${id.toString().padLeft(4, '0')}',
        'version': i % 7 == 0 ? 2 : 1,
        'project': project,
        'requester': requester,
        'project_manager': status == 'draft' ? null : pm,
        'purpose': purposes[i % purposes.length],
        'needed_on': _ymd(created.add(Duration(days: 7 + i % 10))),
        'submitted_at': status == 'draft' ? null : at(1),
        'created_at': _iso(created),
        'lines': lines,
        'approvals': approvals,
      };
      _setStatus(r, status);
      _requests.add(r);
    }

    const claimDescs = [
      'Boda boda transport for site supervisor',
      'Lunch allowance for casual labourers',
      'Padlocks for site store',
      'Water pump hire (1 day)',
      'Fuel for generator',
      'Printing of drawings',
    ];
    const claimStatuses = ['submitted', 'submitted', 'approved', 'rejected', 'paid', 'submitted', 'approved'];
    final claimants = [
      {'id': 5, 'name': 'Jane Akello'},
      {'id': 8, 'name': 'Peter Ssemwogerere'},
      {'id': 3, 'name': 'Brian Okello'},
    ];
    for (var i = 0; i < 18; i++) {
      final id = _nextClaimId++;
      final t = _now.subtract(Duration(days: 18 - i, hours: rnd.nextInt(10)));
      var claimant = claimants[i % claimants.length];
      final status = claimStatuses[i % claimStatuses.length];
      if (status == 'submitted' && claimant['id'] == 3) claimant = claimants[0];
      final c = <String, dynamic>{
        'id': id,
        'claim_no': 'CLM-${t.year}-${id.toString().padLeft(4, '0')}',
        'project': _projects[i % _projects.length],
        'claimant': claimant,
        'category': _categories[i % _categories.length],
        'cost_code': i % 3 == 0 ? null : _costCodes[i % _costCodes.length],
        'incurred_on': _ymd(t.subtract(const Duration(days: 1))),
        'amount': '${(5 + rnd.nextInt(180)) * 1000}.00',
        'description': claimDescs[i % claimDescs.length],
        'has_receipt': i % 4 != 3,
        'decision_reason': status == 'rejected' ? 'No receipt attached for this amount.' : null,
        'updated_at': _iso(t),
        '_receipt_pdf': i % 2 == 1,
      };
      _setClaimStatus(c, status);
      _claims.add(c);
    }

    var nid = 1;
    for (final uid in [3, 5, 9]) {
      final waiting = _requests.where((r) => r['status'] == 'submitted').take(4).toList();
      for (var i = 0; i < waiting.length; i++) {
        final r = waiting[i];
        _notifications.add({
          'id': 'f${(nid++).toString().padLeft(7, '0')}-0000-4000-8000-000000000000',
          'user_id': uid,
          'subject': 'Request ${r['request_no']} needs your approval',
          'body': '${r['requester']['name']} requested materials for ${r['project']['name']}: ${r['purpose']}.',
          'kind': 'warn',
          'read': i > 1,
          'created_at': _iso(_now.subtract(Duration(hours: 2 + i * 9))),
          'target': {'type': 'request', 'id': r['id']},
        });
      }
      final approved = _requests.where((r) => r['status'] == 'overall_approved').take(2);
      for (final r in approved) {
        _notifications.add({
          'id': 'f${(nid++).toString().padLeft(7, '0')}-0000-4000-8000-000000000000',
          'user_id': uid,
          'subject': 'Request ${r['request_no']} was approved',
          'body': 'All lines approved. The store will issue the materials.',
          'kind': 'ok',
          'read': true,
          'created_at': _iso(_now.subtract(const Duration(days: 2))),
          'target': {'type': 'request', 'id': r['id']},
        });
      }
      final claim = _claims.firstWhere((c) => c['status'] == 'rejected');
      _notifications.add({
        'id': 'f${(nid++).toString().padLeft(7, '0')}-0000-4000-8000-000000000000',
        'user_id': uid,
        'subject': 'Claim ${claim['claim_no']} was rejected',
        'body': 'Reason: ${claim['decision_reason']}',
        'kind': 'bad',
        'read': false,
        'created_at': _iso(_now.subtract(const Duration(hours: 30))),
        'target': {'type': 'claim', 'id': claim['id']},
      });
      _notifications.add({
        'id': 'f${(nid++).toString().padLeft(7, '0')}-0000-4000-8000-000000000000',
        'user_id': uid,
        'subject': 'Low stock: Rebar Y16',
        'body': 'Main Store is below the minimum level.',
        'kind': 'info',
        'read': true,
        'created_at': _iso(_now.subtract(const Duration(days: 4))),
        'target': {'type': null, 'id': null},
      });
    }
  }

  /// 1x1 PNG (keeps the fake mode free of binary assets).
  static const _samplePng =
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

  static const _samplePdf = '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n'
      '2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n'
      '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 144]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n'
      '4 0 obj<</Length 55>>stream\nBT /F1 18 Tf 40 70 Td (Sample receipt - demo) Tj ET\nendstream endobj\n'
      '5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\n'
      'trailer<</Root 1 0 R>>\n%%EOF\n';
}

class _Validation implements Exception {
  _Validation(this.errors);
  final Map<String, List<String>> errors;
}
