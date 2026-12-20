import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/offline/response_cache.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_exception.dart';
import '../../../core/api/providers.dart';
import '../../../core/format/formatters.dart';
import '../../../core/security/biometric_store.dart';
import '../domain/user.dart';
import 'auth_repository.dart';

sealed class AuthState {
  const AuthState();
}

/// App just started; the splash screen is restoring the session.
class AuthUnknown extends AuthState {
  const AuthUnknown();
}

class AuthSignedOut extends AuthState {
  const AuthSignedOut({this.message});

  /// Why the user was signed out (shown on the login screen), if not voluntary.
  final String? message;
}

class AuthSignedIn extends AuthState {
  const AuthSignedIn(this.user);
  final User user;
}

/// A token exists but `/me` could not be reached (offline / server down).
class AuthRestoreFailed extends AuthState {
  const AuthRestoreFailed(this.message);
  final String message;
}

class AuthController extends Notifier<AuthState> {
  StreamSubscription<SessionEvent>? _sub;

  AuthRepository get _repo => ref.read(authRepositoryProvider);

  @override
  AuthState build() {
    _sub = ref.read(sessionEventsProvider).stream.listen(_onSessionEvent);
    ref.onDispose(() => _sub?.cancel());
    return const AuthUnknown();
  }

  /// Called by the splash screen.
  Future<void> restore() async {
    state = const AuthUnknown();
    final token = await _repo.storedToken();
    if (token == null || token.isEmpty) {
      state = const AuthSignedOut();
      return;
    }
    try {
      state = AuthSignedIn(await _repo.me());
    } on ApiException catch (e) {
      if (e.kind == ApiErrorKind.unauthorized) {
        await _repo.forgetToken();
        await _wipeSavedScreens();
        state = const AuthSignedOut();
      } else if (e.kind == ApiErrorKind.deactivated) {
        await _repo.forgetToken();
        await _wipeSavedScreens();
        state = AuthSignedOut(message: e.message);
      } else {
        state = AuthRestoreFailed(e.message);
      }
    }
  }

  /// Throws [ApiException] on failure (the login screen shows it).
  /// [code] is the authenticator code, sent when the server asked for it (two-step sign-in).
  Future<void> login(String email, String password, String deviceName, {String? code}) async {
    final user = await _repo.login(email: email, password: password, deviceName: deviceName, code: code);
    state = AuthSignedIn(user);
  }

  /// Fingerprint / face sign-in with this phone's device key. Throws [ApiException] on failure.
  Future<void> loginWithBiometricKey(String key, String deviceName) async {
    final user = await _repo.biometricLogin(key: key, deviceName: deviceName);
    state = AuthSignedIn(user);
  }

  /// Other devices are signed out by the server; this phone keeps its fingerprint sign-in.
  Future<void> changePassword(String current, String password, String confirmation) async {
    final keep = (await ref.read(biometricStoreProvider).load())?.key;
    final user = await _repo.changePassword(current: current, password: password, confirmation: confirmation, keepBiometricKey: keep);
    state = AuthSignedIn(user);
  }

  Future<void> updateProfile({required String name, required String email, String? phone, String? currentPassword}) async {
    final user = await _repo.updateProfile(name: name, email: email, phone: phone, currentPassword: currentPassword);
    state = AuthSignedIn(user);
  }

  Future<void> uploadAvatar(String path, String fileName) async {
    state = AuthSignedIn(await _repo.uploadAvatar(path, fileName));
  }

  Future<void> deleteAvatar() async {
    state = AuthSignedIn(await _repo.deleteAvatar());
  }

  /// Re-reads `/me` (e.g. after the app resumes) without disturbing the UI on failure.
  Future<void> refreshUser() async {
    if (state is! AuthSignedIn) return;
    try {
      final user = await _repo.me();
      if (ref.mounted) state = AuthSignedIn(user);
    } on ApiException catch (e) {
      if (e.kind == ApiErrorKind.unauthorized) await _signOutLocally();
    }
  }

  Future<void> logout() async {
    await _repo.logout();
    await _wipeSavedScreens();
    state = const AuthSignedOut();
  }

  Future<void> _signOutLocally({String? message}) async {
    await _repo.forgetToken();
    await _wipeSavedScreens();
    state = AuthSignedOut(message: message);
  }

  /// Saved screens belong to the account that saw them. (The outbox is kept: its documents are sent when that
  /// same account signs in again.)
  Future<void> _wipeSavedScreens() => ref.read(responseCacheProvider).clear();

  void _onSessionEvent(SessionEvent e) {
    switch (e) {
      case SessionEvent.unauthorized:
        if (state is AuthSignedIn) {
          _signOutLocally(message: 'Your session has ended. Please sign in again.');
        }
      case SessionEvent.passwordChangeRequired:
        final s = state;
        if (s is AuthSignedIn && !s.user.mustChangePassword) {
          state = AuthSignedIn(s.user.copyWith(mustChangePassword: true));
        }
      case SessionEvent.deactivated:
        _signOutLocally(message: 'Your account has been deactivated. Contact your administrator.');
      case SessionEvent.twoFactorSetupRequired:
        _signOutLocally(
          message: 'Your role must use two-step sign-in. Set it up on the website under Sign-in & security, then sign in again.',
        );
    }
  }
}

final authControllerProvider = NotifierProvider<AuthController, AuthState>(AuthController.new);

/// The signed-in user, or null.
final currentUserProvider = Provider<User?>((ref) {
  final s = ref.watch(authControllerProvider);
  return s is AuthSignedIn ? s.user : null;
});

/// Formatters configured with the user's currency.
final formattersProvider = Provider<Formatters>((ref) {
  final user = ref.watch(currentUserProvider);
  return Formatters(currency: user?.currency ?? '', currencyDecimals: user?.currencyDecimals ?? 0);
});
