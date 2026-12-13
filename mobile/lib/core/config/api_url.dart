import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// The API address set by the admin in the web app (Settings > Mobile app).
///
/// `/branding` sends it as `api_base_url`. When it differs from the address in use,
/// the app checks that the new server answers, saves it, and uses it from the next start.
/// The build-time `API_BASE_URL` is used until then, and whenever nothing is saved.
abstract class ApiUrlStore {
  Future<String?> load();
  Future<void> save(String url);
}

class SecureApiUrlStore implements ApiUrlStore {
  SecureApiUrlStore([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  static const _key = 'api_base_url';
  final FlutterSecureStorage _storage;

  @override
  Future<String?> load() async {
    try {
      return normalizeApiUrl(await _storage.read(key: _key));
    } catch (_) {
      return null; // a broken keystore must never block start-up
    }
  }

  @override
  Future<void> save(String url) async {
    try {
      await _storage.write(key: _key, value: url);
    } catch (_) {}
  }
}

class MemoryApiUrlStore implements ApiUrlStore {
  MemoryApiUrlStore([this._value]);
  String? _value;

  @override
  Future<String?> load() async => _value;

  @override
  Future<void> save(String url) async => _value = url;
}

/// Overridden in `main()` with the persistent store.
final apiUrlStoreProvider = Provider<ApiUrlStore>((ref) => MemoryApiUrlStore());

/// Answers whether [url] is a working API of this system.
typedef ApiUrlCheck = Future<bool> Function(String url);

/// Overridden in tests; the real check calls `<url>/branding`.
final apiUrlCheckProvider = Provider<ApiUrlCheck>((ref) => checkApiUrl);

/// An `http(s)://host/...` address without trailing slashes, or null when [raw] is not one.
String? normalizeApiUrl(String? raw) {
  final value = (raw ?? '').trim().replaceFirst(RegExp(r'/+$'), '');
  if (value.isEmpty) return null;
  final uri = Uri.tryParse(value);
  if (uri == null || !(uri.scheme == 'https' || uri.scheme == 'http') || uri.host.isEmpty) return null;
  return value;
}

/// True when `<url>/branding` answers with a system name, i.e. the address really is this API.
Future<bool> checkApiUrl(String url) async {
  final dio = Dio(BaseOptions(
    connectTimeout: const Duration(seconds: 10),
    receiveTimeout: const Duration(seconds: 10),
    headers: {'Accept': 'application/json'},
    responseType: ResponseType.json,
  ));
  try {
    final res = await dio.get<dynamic>('$url/branding');
    final data = res.data;
    return res.statusCode == 200 && data is Map && '${data['company_name'] ?? ''}'.trim().isNotEmpty;
  } catch (_) {
    return false;
  } finally {
    dio.close(force: true);
  }
}

/// Saves the address announced by `/branding` for the next start, if it is new and answers.
/// Returns true when a new address was saved. An empty announcement changes nothing.
Future<bool> adoptAnnouncedApiUrl({
  required String? announced,
  required String currentUrl,
  required ApiUrlStore store,
  required ApiUrlCheck check,
}) async {
  final next = normalizeApiUrl(announced);
  if (next == null) return false;
  final saved = await store.load();
  if (next == normalizeApiUrl(currentUrl)) {
    // Changed back before the app restarted: forget the address saved in between.
    if (saved != null && saved != next) await store.save(next);
    return false;
  }
  if (saved == next) return false; // already saved: used from the next start
  if (!await check(next)) return false; // a mistyped address must never strand the app
  await store.save(next);
  return true;
}
