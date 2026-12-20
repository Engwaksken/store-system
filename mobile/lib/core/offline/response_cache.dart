import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'offline_store.dart';

/// The last answer to each screen's data request, so screens already opened still show with no signal.
/// Kept on the phone (app-private folder), capped, and wiped at sign-out.
class ResponseCache {
  ResponseCache(this._store);
  final OfflineStore _store;

  static const file = 'screens.json';
  static const maxEntries = 150;

  Map<String, Map<String, dynamic>>? _entries;
  Future<void>? _loading;
  bool _writing = false;
  bool _dirty = false;

  Future<void> _load() => _loading ??= () async {
    try {
      final raw = await _store.read(file);
      final decoded = raw == null ? const {} : jsonDecode(raw) as Map;
      _entries = {for (final e in decoded.entries) e.key as String: (e.value as Map).cast<String, dynamic>()};
    } catch (_) {
      _entries = {}; // A damaged file is simply started again.
    }
  }();

  static String keyFor(String path, Map<String, dynamic>? query) {
    if (query == null || query.isEmpty) return path;
    final keys = query.keys.toList()..sort();
    return '$path?${keys.map((k) => '$k=${query[k]}').join('&')}';
  }

  Future<Map<String, dynamic>?> get(String key) async {
    await _load();
    return _entries![key];
  }

  Future<void> put(String key, Map<String, dynamic> json) async {
    await _load();
    final entries = _entries!;
    entries.remove(key); // re-insert: most recent last
    entries[key] = json;
    while (entries.length > maxEntries) {
      entries.remove(entries.keys.first);
    }
    await _save();
  }

  Future<void> _save() async {
    if (_writing) {
      _dirty = true;
      return;
    }
    _writing = true;
    try {
      do {
        _dirty = false;
        await _store.write(file, jsonEncode(_entries));
      } while (_dirty);
    } catch (_) {
      // Saving is best effort; the app works without it.
    } finally {
      _writing = false;
    }
  }

  Future<void> clear() async {
    _entries = {};
    _loading = Future.value();
    try {
      await _store.delete(file);
    } catch (_) {}
  }
}

final responseCacheProvider = Provider<ResponseCache>((ref) => ResponseCache(ref.watch(offlineStoreProvider)));

/// True while the server cannot be reached (set by the API client on every request).
class Reachability extends Notifier<bool> {
  @override
  bool build() => false;

  void set(bool offline) {
    if (state != offline) state = offline;
  }
}

final offlineProvider = NotifierProvider<Reachability, bool>(Reachability.new);
