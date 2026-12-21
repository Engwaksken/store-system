import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:share_plus/share_plus.dart';

/// Hands a saved file to the phone's share sheet (WhatsApp, email, Drive...); replaced in tests.
/// Arguments: file path, MIME type, subject line.
final shareFileProvider = Provider<Future<void> Function(String path, String mimeType, String subject)>(
  (ref) =>
      (path, mimeType, subject) => SharePlus.instance.share(
        ShareParams(
          files: [XFile(path, mimeType: mimeType)],
          subject: subject,
          title: subject,
        ),
      ),
);
