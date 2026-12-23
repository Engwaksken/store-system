/// Compile-time configuration, set with `--dart-define`. The API address can later be
/// replaced by the one the admin sets in the web app (Settings > Mobile app).
///
/// ```sh
/// flutter run --dart-define=API_BASE_URL=https://staging.example.com/api/v1
/// flutter run --dart-define=USE_FAKE_API=true
/// ```
class AppConfig {
  const AppConfig({required this.apiBaseUrl, required this.useFakeApi});

  /// Values baked in at build time.
  static const AppConfig fromEnvironment = AppConfig(
    apiBaseUrl: String.fromEnvironment(
      'API_BASE_URL',
      defaultValue: 'https://archwaysholdings.com/api/v1',
    ),
    useFakeApi: bool.fromEnvironment('USE_FAKE_API', defaultValue: false),
  );

  /// Base URL of the JSON API, without a trailing slash.
  final String apiBaseUrl;

  /// When true, every API call is answered by an in-memory fake backend.
  final bool useFakeApi;

  /// The same settings with the API address saved from Settings > Mobile app (see `api_url.dart`).
  AppConfig withApiBaseUrl(String url) => AppConfig(apiBaseUrl: url, useFakeApi: useFakeApi);

  String get normalizedBaseUrl => apiBaseUrl.endsWith('/')
      ? apiBaseUrl.substring(0, apiBaseUrl.length - 1)
      : apiBaseUrl;

  /// A page of the website this app belongs to (same server as the API), e.g. `/counts`.
  Uri webPage(String path) => Uri.parse(apiBaseUrl).resolve(path);

  /// Shown only until the system name arrives from the server (`/branding`).
  /// Everywhere in the UI, read `appNameProvider` instead.
  static const String fallbackAppName = 'Archways Holdings';
}
