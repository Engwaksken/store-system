import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pdfx/pdfx.dart';

import '../util/share.dart';
import 'common.dart';

/// Saves a file where the user picks in Android's save dialog (Downloads, Drive...), no storage permission needed.
/// Returns false when the user closes the dialog. Replaced in tests.
final saveFileProvider = Provider<Future<bool> Function(String fileName, Uint8List bytes, String mimeType)>(
  (ref) =>
      (fileName, bytes, mimeType) async =>
          await FilePicker.saveFile(
            fileName: fileName,
            bytes: bytes,
            mimeType: mimeType,
            dialogTitle: 'Save $fileName',
          ) !=
          null,
);

/// Draws the PDF's pages and reports (current page, page count). Replaced in tests, where there is no PDF renderer.
final pdfPagesProvider = Provider<Widget Function(Uint8List bytes, void Function(int page, int count) onPage)>(
  (ref) =>
      (bytes, onPage) => _PdfPages(bytes: bytes, onPage: onPage),
);

/// A PDF (a branded report, a voucher...) shown inside the app, with Save and Share.
class PdfViewerScreen extends ConsumerStatefulWidget {
  const PdfViewerScreen({
    super.key,
    required this.title,
    required this.fileName,
    required this.bytes,
    required this.path,
  });

  final String title;
  final String fileName;
  final Uint8List bytes;

  /// The same file saved in the app's temporary folder, for the share sheet.
  final String path;

  @override
  ConsumerState<PdfViewerScreen> createState() => _PdfViewerScreenState();
}

class _PdfViewerScreenState extends ConsumerState<PdfViewerScreen> {
  int _page = 1;
  int _count = 0;
  bool _busy = false;

  Future<void> _save() async {
    setState(() => _busy = true);
    try {
      final saved = await ref.read(saveFileProvider)(widget.fileName, widget.bytes, 'application/pdf');
      if (saved && mounted) showSnack(context, 'Saved ${widget.fileName}.');
    } catch (e) {
      if (mounted) showSnack(context, 'Could not save the PDF.', error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _share() async {
    try {
      await ref.read(shareFileProvider)(widget.path, 'application/pdf', widget.title);
    } catch (_) {
      if (mounted) showSnack(context, 'Could not share the PDF.', error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.title),
        actions: [
          IconButton(tooltip: 'Save', onPressed: _busy ? null : _save, icon: const Icon(Icons.download_outlined)),
          IconButton(tooltip: 'Share', onPressed: _share, icon: const Icon(Icons.share_outlined)),
        ],
      ),
      backgroundColor: theme.colorScheme.surfaceContainerHighest,
      body: Stack(
        children: [
          Positioned.fill(
            child: ref.watch(pdfPagesProvider)(widget.bytes, (page, count) {
              if (mounted && (page != _page || count != _count)) {
                setState(() {
                  _page = page;
                  _count = count;
                });
              }
            }),
          ),
          if (_count > 1)
            Positioned(
              bottom: 16,
              left: 0,
              right: 0,
              child: Center(
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: theme.colorScheme.inverseSurface.withValues(alpha: .85),
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                    child: Text(
                      'Page $_page of $_count',
                      style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.onInverseSurface),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// The pages, drawn by the phone's own PDF renderer; pinch to zoom, scroll between pages.
class _PdfPages extends StatefulWidget {
  const _PdfPages({required this.bytes, required this.onPage});
  final Uint8List bytes;
  final void Function(int page, int count) onPage;

  @override
  State<_PdfPages> createState() => _PdfPagesState();
}

class _PdfPagesState extends State<_PdfPages> {
  late final _controller = PdfControllerPinch(document: PdfDocument.openData(widget.bytes));

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => PdfViewPinch(
    controller: _controller,
    onDocumentLoaded: (doc) => widget.onPage(1, doc.pagesCount),
    onPageChanged: (page) => widget.onPage(page, _controller.pagesCount ?? 0),
    onDocumentError: (_) =>
        showSnack(context, 'This PDF could not be shown. Use Share to open it in another app.', error: true),
  );
}
