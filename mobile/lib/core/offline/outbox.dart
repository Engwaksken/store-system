import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../api/api_client.dart';
import '../api/api_exception.dart';
import '../api/providers.dart';
import '../util/data_revision.dart';
import '../../features/auth/data/auth_controller.dart';
import 'offline_store.dart';

/// A photo waiting with its document, sent in form field [field] (e.g. `photos_balance`).
class OutboxPhoto {
  const OutboxPhoto({required this.field, required this.path, required this.name});
  final String field;
  final String path;
  final String name;

  Map<String, dynamic> toJson() => {'field': field, 'path': path, 'name': name};

  factory OutboxPhoto.fromJson(Map<String, dynamic> j) =>
      OutboxPhoto(field: j['field'] as String, path: j['path'] as String, name: j['name'] as String);
}

/// A document saved on the phone because the server could not be reached. It is sent later with the same
/// one-time key, so the server never records it twice, even if the first attempt did arrive.
class OutboxEntry {
  const OutboxEntry({
    required this.key,
    required this.userId,
    required this.kind,
    required this.title,
    required this.path,
    required this.body,
    required this.savedAt,
    this.photoPath,
    this.photoName,
    this.photos = const [],
    this.attempts = 0,
    this.problem,
  });

  final String key;
  final int userId;

  /// issue | return | receipt | transfer | site_report
  final String kind;

  /// What the user sees, e.g. "Issue on MR-00042".
  final String title;
  final String path;
  final Map<String, dynamic> body;
  final DateTime savedAt;

  /// Delivery-note photo sent with a receipt, kept in the app's own folder until sent.
  final String? photoPath;
  final String? photoName;

  /// Photos of a site report, kept the same way.
  final List<OutboxPhoto> photos;
  final int attempts;

  /// Set when the server refused it (e.g. not enough stock any more): it waits for the user, it is never retried blindly.
  final String? problem;

  bool get needsAttention => problem != null;
  int get photoCount => photos.length + (photoPath == null ? 0 : 1);
  Iterable<String> get _files => [?photoPath, for (final p in photos) p.path];

  OutboxEntry copyWith({int? attempts, String? problem, bool clearProblem = false}) => OutboxEntry(
    key: key,
    userId: userId,
    kind: kind,
    title: title,
    path: path,
    body: body,
    savedAt: savedAt,
    photoPath: photoPath,
    photoName: photoName,
    photos: photos,
    attempts: attempts ?? this.attempts,
    problem: clearProblem ? null : (problem ?? this.problem),
  );

  Map<String, dynamic> toJson() => {
    'key': key,
    'user_id': userId,
    'kind': kind,
    'title': title,
    'path': path,
    'body': body,
    'saved_at': savedAt.toIso8601String(),
    'photo_path': photoPath,
    'photo_name': photoName,
    'photos': [for (final p in photos) p.toJson()],
    'attempts': attempts,
    'problem': problem,
  };

  factory OutboxEntry.fromJson(Map<String, dynamic> j) => OutboxEntry(
    key: j['key'] as String,
    userId: j['user_id'] as int,
    kind: j['kind'] as String,
    title: j['title'] as String,
    path: j['path'] as String,
    body: (j['body'] as Map).cast<String, dynamic>(),
    savedAt: DateTime.parse(j['saved_at'] as String),
    photoPath: j['photo_path'] as String?,
    photoName: j['photo_name'] as String?,
    photos: [for (final p in (j['photos'] as List?) ?? const []) OutboxPhoto.fromJson((p as Map).cast<String, dynamic>())],
    attempts: (j['attempts'] as int?) ?? 0,
    problem: j['problem'] as String?,
  );
}

/// Thrown by a repository instead of the network error when the document was saved in the outbox.
class SavedOffline implements Exception {
  const SavedOffline(this.entry);
  final OutboxEntry entry;

  String get message => '${entry.title} saved on this phone: no connection. It is sent automatically when the signal is back.';

  @override
  String toString() => message;
}

/// A lost connection or a timeout: the request may or may not have arrived, so it is safe to queue and resend.
bool isUnreachable(Object e) => e is ApiException && (e.kind == ApiErrorKind.network || e.kind == ApiErrorKind.timeout);

class OutboxState {
  const OutboxState({this.entries = const [], this.sending = false, this.lastSent = 0});
  final List<OutboxEntry> entries;
  final bool sending;

  /// Documents sent by the last run, for a short confirmation.
  final int lastSent;

  int get waiting => entries.where((e) => !e.needsAttention).length;
  int get problems => entries.where((e) => e.needsAttention).length;
  bool get isEmpty => entries.isEmpty;
}

/// How often the outbox tries again while it holds documents (null: only on demand; used by tests).
final outboxRetryIntervalProvider = Provider<Duration?>((ref) => const Duration(seconds: 45));

/// The current user's outbox. Entries of another account stay on the phone, untouched, until that account signs in.
class Outbox extends Notifier<OutboxState> {
  static const file = 'outbox.json';

  List<OutboxEntry> _all = [];
  Timer? _timer;
  bool _loaded = false;

  OfflineStore get _store => ref.read(offlineStoreProvider);
  ApiClient get _api => ref.read(apiClientProvider);
  int? get _userId => ref.read(currentUserProvider)?.id;

  @override
  OutboxState build() {
    ref.watch(currentUserProvider.select((u) => u?.id));
    ref.onDispose(() => _timer?.cancel());
    _timer?.cancel();
    _timer = null;
    Future.microtask(_load);
    return const OutboxState();
  }

  Future<void> _load() async {
    if (!_loaded) {
      try {
        final raw = await _store.read(file);
        if (raw != null) {
          _all = [for (final e in jsonDecode(raw) as List) OutboxEntry.fromJson((e as Map).cast<String, dynamic>())];
        }
      } catch (_) {
        _all = [];
      }
      _loaded = true;
    }
    _publish();
  }

  void _publish({bool? sending, int? lastSent}) {
    final uid = _userId;
    final mine = [
      for (final e in _all)
        if (e.userId == uid) e,
    ];
    state = OutboxState(entries: mine, sending: sending ?? state.sending, lastSent: lastSent ?? state.lastSent);
    final every = ref.read(outboxRetryIntervalProvider);
    if (mine.any((e) => !e.needsAttention) && every != null) {
      _timer ??= Timer.periodic(every, (_) => flush());
    } else {
      _timer?.cancel();
      _timer = null;
    }
  }

  Future<void> _persist() => _store.write(file, jsonEncode([for (final e in _all) e.toJson()]));

  /// Saves a document to send later. [noteField] gets "(recorded offline at ...)" so the office can see the real time.
  Future<OutboxEntry> add({
    required String kind,
    required String title,
    required String path,
    required Map<String, dynamic> body,
    String? noteField,
    String? photoPath,
    String? photoName,
    List<OutboxPhoto> photos = const [],
  }) async {
    await _load();
    final uid = _userId;
    if (uid == null) throw StateError('Not signed in');
    final key = body['idempotency_key'] as String;
    final b = Map<String, dynamic>.of(body);
    if (noteField != null) {
      final now = DateTime.now();
      final stamp = '(Recorded on the phone without signal on ${now.year}-${_pad(now.month)}-${_pad(now.day)} at ${_pad(now.hour)}:${_pad(now.minute)})';
      final existing = (b[noteField] as String?)?.trim() ?? '';
      b[noteField] = existing.isEmpty ? stamp : '$existing $stamp';
    }
    String? kept;
    if (photoPath != null) {
      try {
        kept = await _store.keep(photoPath, photoName ?? 'photo.jpg');
      } catch (_) {
        kept = photoPath;
      }
    }
    final keptPhotos = <OutboxPhoto>[];
    for (final p in photos) {
      var path = p.path;
      try {
        path = await _store.keep(p.path, p.name);
      } catch (_) {}
      keptPhotos.add(OutboxPhoto(field: p.field, path: path, name: p.name));
    }
    final entry = OutboxEntry(
      key: key,
      userId: uid,
      kind: kind,
      title: title,
      path: path,
      body: b,
      savedAt: DateTime.now(),
      photoPath: kept,
      photoName: photoName,
      photos: keptPhotos,
    );
    _all = [
      for (final e in _all)
        if (e.key != key) e,
      entry,
    ];
    await _persist();
    _publish();
    return entry;
  }

  /// Sends what is waiting, oldest first. Stops at the first lost connection (no point trying the rest);
  /// a refusal by the server marks that document for the user and moves on.
  Future<void> flush({bool includeProblems = false}) async {
    await _load();
    if (state.sending || _userId == null) return;
    final queue = [
      for (final e in state.entries)
        if (includeProblems || !e.needsAttention) e,
    ];
    if (queue.isEmpty) return;
    _publish(sending: true, lastSent: 0);
    var sent = 0;
    try {
      for (final e in queue) {
        try {
          await _send(e);
          sent++;
          _all.removeWhere((x) => x.key == e.key);
          for (final f in e._files) {
            unawaited(_store.deleteFile(f).catchError((_) {}));
          }
          await _persist();
        } catch (err) {
          if (isUnreachable(err) || err is ApiException && _transient(err.kind)) {
            _replace(e.copyWith(attempts: e.attempts + 1, clearProblem: true));
            await _persist();
            break;
          }
          if (err is ApiException && _sessionProblem(err.kind)) break; // sign-in screen takes over; keep everything
          _replace(e.copyWith(attempts: e.attempts + 1, problem: ApiException.messageOf(err)));
          await _persist();
        }
      }
    } finally {
      _publish(sending: false, lastSent: sent);
      if (sent > 0) ref.read(dataRevisionProvider.notifier).bump();
    }
  }

  Future<void> retry(String key) async {
    final e = _all.where((x) => x.key == key).firstOrNull;
    if (e == null) return;
    _replace(e.copyWith(clearProblem: true));
    await _persist();
    _publish();
    await flush();
  }

  /// Throws the document away (the user decided not to send it).
  Future<void> discard(String key) async {
    final e = _all.where((x) => x.key == key).firstOrNull;
    if (e == null) return;
    _all.removeWhere((x) => x.key == key);
    for (final f in e._files) {
      await _store.deleteFile(f).catchError((_) {});
    }
    await _persist();
    _publish();
  }

  Future<void> _send(OutboxEntry e) async {
    if (e.photoCount == 0) {
      await _api.post(e.path, body: e.body);
      return;
    }
    final form = FormData.fromMap({
      ...e.body,
      if (e.photoPath != null) 'photos': [await MultipartFile.fromFile(e.photoPath!, filename: e.photoName ?? 'photo.jpg')],
      for (final field in {for (final p in e.photos) p.field})
        field: [
          for (final p in e.photos)
            if (p.field == field) await MultipartFile.fromFile(p.path, filename: p.name),
        ],
    }, ListFormat.multiCompatible);
    await _api.postMultipart(e.path, form);
  }

  void _replace(OutboxEntry e) => _all = [for (final x in _all) x.key == e.key ? e : x];

  static bool _transient(ApiErrorKind k) => k == ApiErrorKind.server || k == ApiErrorKind.rateLimited || k == ApiErrorKind.unknown;

  static bool _sessionProblem(ApiErrorKind k) =>
      k == ApiErrorKind.unauthorized ||
      k == ApiErrorKind.passwordChangeRequired ||
      k == ApiErrorKind.deactivated ||
      k == ApiErrorKind.twoFactorRequired ||
      k == ApiErrorKind.twoFactorSetupRequired;

  static String _pad(int n) => n.toString().padLeft(2, '0');
}

final outboxProvider = NotifierProvider<Outbox, OutboxState>(Outbox.new);
