import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/providers.dart';
import '../widgets/common.dart';

/// Opens a link in the browser; replaced in tests.
final openLinkProvider = Provider<Future<bool> Function(Uri)>(
  (ref) => (uri) => launchUrl(uri, mode: LaunchMode.externalApplication),
);

/// For work that is only possible on the website: says so, then opens [path] there in the browser.
Future<void> openWebsite(
  BuildContext context,
  WidgetRef ref, {
  required String path,
  required String title,
  required String message,
}) async {
  final ok = await confirmDialog(
    context,
    title: title,
    message: '$message You may need to sign in there.',
    confirmLabel: 'Open website',
  );
  if (!ok || !context.mounted) return;
  final uri = ref.read(appConfigProvider).webPage(path);
  var opened = false;
  try {
    opened = await ref.read(openLinkProvider)(uri);
  } catch (_) {
    // No browser on this phone: handled below.
  }
  if (!opened && context.mounted) showSnack(context, 'Could not open the browser. Go to $uri', error: true);
}
