import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/api/providers.dart';
import '../../../core/config/branding.dart';
import '../../../core/fake/fake_backend.dart';
import '../../../core/security/biometric_lock.dart';
import '../../../core/theme/app_theme.dart';
import '../data/auth_controller.dart';
import '../data/auth_repository.dart';
import 'splash_screen.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();

  /// The server asked for the authenticator code (two-step sign-in is on for this account).
  bool _needCode = false;
  bool _obscure = true;
  bool _busy = false;
  bool _bioBusy = false;
  String? _error;
  Map<String, String> _fieldErrors = const {};

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _error = null;
      _fieldErrors = const {};
    });
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      final device = await ref.read(deviceNameProvider.future);
      await ref
          .read(authControllerProvider.notifier)
          .login(_email.text, _password.text, device, code: _needCode ? _code.text : null);
      // The router redirects on success.
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        if (e.kind == ApiErrorKind.twoFactorRequired) {
          _needCode = true;
          _error = null;
        } else if (e.isValidation && e.fieldErrors.isNotEmpty) {
          _fieldErrors = {
            for (final k in ['email', 'password', 'code'])
              if (e.fieldError(k) != null) k: e.fieldError(k)!,
          };
          if (_fieldErrors.isEmpty) _error = e.message;
        } else {
          _error = e.message;
        }
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _biometricSignIn() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _error = null;
      _fieldErrors = const {};
      _bioBusy = true;
    });
    final error = await ref.read(biometricProvider.notifier).signIn();
    // On success the router redirects.
    if (!mounted) return;
    setState(() {
      _bioBusy = false;
      _error = error;
    });
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final biometric = ref.watch(biometricProvider).credential;
    final config = ref.watch(appConfigProvider);
    final appName = ref.watch(appNameProvider);
    final subtitle = ref.watch(appSubtitleProvider);
    final brand = ref.watch(brandColorsProvider);
    final onBrand = BrandColors.onColor(brand.primary);
    final auth = ref.watch(authControllerProvider);
    final signedOutReason = auth is AuthSignedOut ? auth.message : null;
    final banner = _error ?? signedOutReason;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: onBrand == Colors.white ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
      child: Scaffold(
        backgroundColor: theme.colorScheme.surface,
        body: SingleChildScrollView(
          child: Column(
            children: [
              _BrandBand(name: appName, subtitle: subtitle, brand: brand, onBrand: onBrand),
              SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 440),
                    child: Form(
                      key: _form,
                      child: AutofillGroup(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Semantics(
                              header: true,
                              child: Text(
                                'Welcome back',
                                style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                              ),
                            ),
                            const SizedBox(height: 16),
                            if (config.useFakeApi) ...[
                              _Notice(
                                icon: Icons.science_outlined,
                                text:
                                    'Demo mode: any e-mail, password "${FakeBackend.password}". '
                                    'Use an e-mail containing "engineer" for a site engineer, "new" to test the '
                                    'forced password change.',
                              ),
                              const SizedBox(height: 12),
                            ],
                            if (banner != null) ...[
                              _Notice(icon: Icons.error_outline, text: banner, error: true),
                              const SizedBox(height: 12),
                            ],
                            TextFormField(
                              key: const Key('login-email'),
                              controller: _email,
                              keyboardType: TextInputType.emailAddress,
                              textInputAction: TextInputAction.next,
                              autofillHints: const [AutofillHints.username, AutofillHints.email],
                              autocorrect: false,
                              enabled: !_busy,
                              decoration: InputDecoration(
                                labelText: 'E-mail',
                                prefixIcon: const Icon(Icons.alternate_email),
                                errorText: _fieldErrors['email'],
                                errorMaxLines: 3,
                              ),
                              validator: (v) {
                                final s = (v ?? '').trim();
                                if (s.isEmpty) return 'Enter your e-mail';
                                if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(s)) {
                                  return 'Enter a valid e-mail address';
                                }
                                return null;
                              },
                            ),
                            const SizedBox(height: 14),
                            TextFormField(
                              key: const Key('login-password'),
                              controller: _password,
                              obscureText: _obscure,
                              textInputAction: TextInputAction.done,
                              autofillHints: const [AutofillHints.password],
                              enabled: !_busy,
                              onFieldSubmitted: (_) => _submit(),
                              decoration: InputDecoration(
                                labelText: 'Password',
                                prefixIcon: const Icon(Icons.lock_outline),
                                errorText: _fieldErrors['password'],
                                suffixIcon: IconButton(
                                  tooltip: _obscure ? 'Show password' : 'Hide password',
                                  icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                                  onPressed: () => setState(() => _obscure = !_obscure),
                                ),
                              ),
                              validator: (v) => (v ?? '').isEmpty ? 'Enter your password' : null,
                            ),
                            if (_needCode) ...[
                              const SizedBox(height: 14),
                              TextFormField(
                                key: const Key('login-code'),
                                controller: _code,
                                autofocus: true,
                                keyboardType: TextInputType.visiblePassword,
                                textInputAction: TextInputAction.done,
                                autofillHints: const [AutofillHints.oneTimeCode],
                                enabled: !_busy,
                                onFieldSubmitted: (_) => _submit(),
                                decoration: InputDecoration(
                                  labelText: 'Authenticator code',
                                  helperText: 'The 6-digit code from your authenticator app, or a recovery code.',
                                  prefixIcon: const Icon(Icons.shield_outlined),
                                  errorText: _fieldErrors['code'],
                                ),
                                validator: (v) => (v ?? '').trim().isEmpty ? 'Enter the code' : null,
                              ),
                            ],
                            const SizedBox(height: 20),
                            FilledButton(
                              key: const Key('login-submit'),
                              onPressed: _busy || _bioBusy ? null : _submit,
                              child: _busy
                                  ? SizedBox(
                                      width: 22,
                                      height: 22,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2.5,
                                        color: theme.colorScheme.onPrimary,
                                      ),
                                    )
                                  : const Text('Sign in'),
                            ),
                            if (biometric != null) ...[
                              const SizedBox(height: 12),
                              OutlinedButton.icon(
                                key: const Key('login-biometric'),
                                onPressed: _busy || _bioBusy ? null : _biometricSignIn,
                                icon: _bioBusy
                                    ? const SizedBox(
                                        width: 18,
                                        height: 18,
                                        child: CircularProgressIndicator(strokeWidth: 2.5),
                                      )
                                    : const Icon(Icons.fingerprint),
                                label: const Text('Sign in with fingerprint or face'),
                              ),
                              const SizedBox(height: 4),
                              Text(
                                'as ${biometric.name.isEmpty ? biometric.email : biometric.name}',
                                textAlign: TextAlign.center,
                                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                              ),
                            ],
                            const SizedBox(height: 12),
                            Text(
                              'Forgot your password? Ask your administrator to reset it.',
                              style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                              textAlign: TextAlign.center,
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Company logo and name on the system colour, with a thin accent line under it, as on the web sign-in page.
class _BrandBand extends StatelessWidget {
  const _BrandBand({required this.name, required this.subtitle, required this.brand, required this.onBrand});
  final String name;
  final String? subtitle;
  final BrandColors brand;
  final Color onBrand;

  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    decoration: BoxDecoration(
      color: brand.primary,
      border: Border(bottom: BorderSide(color: brand.accent, width: 4)),
    ),
    child: SafeArea(
      bottom: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 28, 20, 24),
        child: Column(
          children: [
            const BrandLogo(width: 112, onDark: true),
            const SizedBox(height: 16),
            Text(
              name,
              textAlign: TextAlign.center,
              style: TextStyle(color: onBrand, fontSize: 22, fontWeight: FontWeight.w700),
            ),
            if (subtitle != null) ...[
              const SizedBox(height: 2),
              Text(
                subtitle!,
                textAlign: TextAlign.center,
                style: TextStyle(color: onBrand.withValues(alpha: 0.85)),
              ),
            ],
          ],
        ),
      ),
    ),
  );
}

class _Notice extends StatelessWidget {
  const _Notice({required this.icon, required this.text, this.error = false});
  final IconData icon;
  final String text;
  final bool error;

  @override
  Widget build(BuildContext context) {
    final c = ToneColors.of(error ? Tone.rejected : Tone.gold, Theme.of(context).brightness);
    return Semantics(
      liveRegion: error,
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: c.background, borderRadius: BorderRadius.circular(10)),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, color: c.foreground, size: 20),
            const SizedBox(width: 10),
            Expanded(
              child: Text(text, style: TextStyle(color: c.foreground)),
            ),
          ],
        ),
      ),
    );
  }
}
