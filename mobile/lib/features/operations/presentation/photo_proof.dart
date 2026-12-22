import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/widgets/common.dart';
import '../../auth/data/auth_controller.dart';
import '../data/ops_repository.dart';
import '../domain/ops_models.dart';

/// A photo chosen on the device, ready to upload.
class PickedPhoto {
  const PickedPhoto({required this.path, required this.name, this.bytes});
  final String path;
  final String name;

  /// Set in tests (no file system); otherwise the file at [path] is sent.
  final List<int>? bytes;

  Future<MultipartFile> toMultipart() async =>
      bytes != null ? MultipartFile.fromBytes(bytes!, filename: name) : MultipartFile.fromFile(path, filename: name);
}

typedef PhotoPick = Future<PickedPhoto?> Function(BuildContext context, {required bool camera});

/// Camera / gallery picker; replaced in tests.
final photoPickerProvider = Provider<PhotoPick>((ref) => (context, {required camera}) async {
      final image = await ImagePicker().pickImage(
        source: camera ? ImageSource.camera : ImageSource.gallery,
        imageQuality: 80,
        maxWidth: 2400,
        maxHeight: 2400,
      );
      if (image == null) return null;
      final name = image.name.contains('.') ? image.name : '${image.name}.jpg';
      return PickedPhoto(path: image.path, name: name);
    });

/// Asks camera or gallery, then picks. Null when cancelled.
Future<PickedPhoto?> pickPhoto(BuildContext context, WidgetRef ref) async {
  final camera = await showModalBottomSheet<bool>(
    context: context,
    builder: (context) => SafeArea(
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        ListTile(
          key: const Key('photo-source-camera'),
          leading: const Icon(Icons.photo_camera_outlined),
          title: const Text('Take a photo'),
          onTap: () => Navigator.pop(context, true),
        ),
        ListTile(
          leading: const Icon(Icons.photo_library_outlined),
          title: const Text('Choose from gallery'),
          onTap: () => Navigator.pop(context, false),
        ),
      ]),
    ),
  );
  if (camera == null || !context.mounted) return null;
  try {
    return await ref.read(photoPickerProvider)(context, camera: camera);
  } on PlatformException catch (e) {
    if (context.mounted) showSnack(context, e.message ?? 'The camera could not be opened.', error: true);
    return null;
  }
}

/// Photos on a receipt / issue with an "Add photo" button for those allowed. [docPath] is `/receipts/12` or `/issues/7`.
class PhotoProofSection extends ConsumerStatefulWidget {
  const PhotoProofSection({super.key, required this.proof, required this.docPath, required this.onChanged});
  final PhotoProof proof;
  final String docPath;
  final VoidCallback onChanged;

  @override
  ConsumerState<PhotoProofSection> createState() => _PhotoProofSectionState();
}

class _PhotoProofSectionState extends ConsumerState<PhotoProofSection> {
  bool _busy = false;

  Future<void> _add() async {
    final kinds = widget.proof.kinds;
    final kind = kinds.length == 1
        ? kinds.keys.first
        : await showModalBottomSheet<String>(
            context: context,
            builder: (context) => SafeArea(
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                const ListTile(title: Text('What does the photo show?')),
                for (final k in kinds.entries)
                  ListTile(key: Key('photo-kind-${k.key}'), title: Text(k.value), onTap: () => Navigator.pop(context, k.key)),
              ]),
            ),
          );
    if (kind == null || !mounted) return;
    final photo = await pickPhoto(context, ref);
    if (photo == null || !mounted) return;
    setState(() => _busy = true);
    try {
      await ref.read(opsRepositoryProvider).addPhoto(widget.docPath, photo, kind: kind);
      if (!mounted) return;
      showSnack(context, 'Photo added.');
      widget.onChanged();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = widget.proof;
    if (p.photos.isEmpty && !p.canAdd) return const SizedBox.shrink();
    final f = ref.watch(formattersProvider);
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(children: [
          const Expanded(child: SectionTitle('Photos', icon: Icons.photo_camera_outlined)),
          if (p.canAdd)
            _busy
                ? const Padding(padding: EdgeInsets.all(8), child: SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2)))
                : TextButton.icon(
                    key: const Key('photo-add'),
                    onPressed: _add,
                    icon: const Icon(Icons.add_a_photo_outlined),
                    label: const Text('Add photo'),
                  ),
        ]),
        if (p.photos.isEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text('No photos yet.', style: TextStyle(color: muted)),
          )
        else
          PhotoGrid(
            children: [
              for (final photo in p.photos)
                Card(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      AspectRatio(aspectRatio: 4 / 3, child: _Thumb(photo: photo, all: p.photos)),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(10, 8, 10, 10),
                        child: Text.rich(
                          TextSpan(
                            children: [
                              TextSpan(text: photo.kindLabel, style: const TextStyle(fontWeight: FontWeight.w700)),
                              TextSpan(text: '\n${photo.by ?? ''} · ${f.date(photo.at?.substring(0, 10))}', style: TextStyle(color: muted)),
                            ],
                          ),
                          style: Theme.of(context).textTheme.bodySmall,
                          maxLines: 4,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

/// Equal tiles across the full width: two on a phone, more on a tablet, one when the text is very large.
class PhotoGrid extends StatelessWidget {
  const PhotoGrid({super.key, required this.children});
  final List<Widget> children;

  static const _gap = 10.0;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, c) {
      final room = c.maxWidth / MediaQuery.textScalerOf(context).scale(1);
      final columns = (room / 150).floor().clamp(1, 4);
      final width = (c.maxWidth - _gap * (columns - 1)) / columns;
      return Wrap(
        spacing: _gap,
        runSpacing: _gap,
        children: [for (final child in children) SizedBox(width: width, child: child)],
      );
    },
  );
}

/// A photo decoded at the size it is shown, so a page of photos stays light on a small phone.
Widget _picture(BuildContext context, ImageProvider image, {required double width}) => Image(
  image: ResizeImage(image, width: (width * MediaQuery.devicePixelRatioOf(context)).round(), policy: ResizeImagePolicy.fit),
  fit: BoxFit.cover,
  width: double.infinity,
  height: double.infinity,
  errorBuilder: (_, _, _) => const _NoPicture(Icons.broken_image_outlined),
);

class _NoPicture extends StatelessWidget {
  const _NoPicture(this.icon);
  final IconData icon;

  @override
  Widget build(BuildContext context) => ColoredBox(
    color: Theme.of(context).colorScheme.surfaceContainerHighest,
    child: SizedBox.expand(child: Icon(icon, size: 32, color: Theme.of(context).colorScheme.onSurfaceVariant)),
  );
}

/// Thumbnail of a photo chosen on the device, before it is sent.
class PickedPhotoThumb extends StatelessWidget {
  const PickedPhotoThumb({super.key, required this.photo});
  final PickedPhoto photo;

  @override
  Widget build(BuildContext context) => _picture(
    context,
    photo.bytes != null ? MemoryImage(Uint8List.fromList(photo.bytes!)) : FileImage(File(photo.path)),
    width: 200,
  );
}

class _Thumb extends ConsumerWidget {
  const _Thumb({required this.photo, required this.all});
  final DocPhoto photo;
  final List<DocPhoto> all;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!photo.isImage) return const _NoPicture(Icons.picture_as_pdf_outlined);
    return ref.watch(photoBytesProvider(photo.url)).when(
      loading: () => const Skeleton(height: double.infinity, radius: 0),
      error: (_, _) => const _NoPicture(Icons.broken_image_outlined),
      data: (file) => Semantics(
        label: 'Open photo: ${photo.kindLabel}',
        image: true,
        button: true,
        child: Stack(
          fit: StackFit.expand,
          children: [
            _picture(context, MemoryImage(file.bytes), width: 220),
            Material(
              type: MaterialType.transparency,
              child: InkWell(
                onTap: () {
                  final images = all.where((p) => p.isImage).toList();
                  Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      fullscreenDialog: true,
                      builder: (_) => PhotoViewer(photos: images, start: images.indexOf(photo)),
                    ),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Full-screen photos: swipe between them, pinch to zoom.
class PhotoViewer extends ConsumerStatefulWidget {
  const PhotoViewer({super.key, required this.photos, required this.start});
  final List<DocPhoto> photos;
  final int start;

  @override
  ConsumerState<PhotoViewer> createState() => _PhotoViewerState();
}

class _PhotoViewerState extends ConsumerState<PhotoViewer> {
  late final _pages = PageController(initialPage: widget.start);
  final _zoom = TransformationController();
  late int _at = widget.start;
  bool _zoomed = false;

  @override
  void initState() {
    super.initState();
    // While zoomed in, a drag moves the picture instead of turning the page.
    _zoom.addListener(() {
      final zoomed = _zoom.value.getMaxScaleOnAxis() > 1.01;
      if (zoomed != _zoomed) setState(() => _zoomed = zoomed);
    });
  }

  @override
  void dispose() {
    _pages.dispose();
    _zoom.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final f = ref.watch(formattersProvider);
    final photo = widget.photos[_at];
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        backgroundColor: Colors.black,
        foregroundColor: Colors.white,
        titleTextStyle: Theme.of(context).textTheme.titleMedium?.copyWith(color: Colors.white),
        title: Text('${_at + 1} of ${widget.photos.length}'),
      ),
      body: PageView.builder(
        controller: _pages,
        physics: _zoomed ? const NeverScrollableScrollPhysics() : null,
        itemCount: widget.photos.length,
        onPageChanged: (i) {
          _zoom.value = Matrix4.identity();
          setState(() => _at = i);
        },
        itemBuilder: (context, i) => ref.watch(photoBytesProvider(widget.photos[i].url)).when(
          loading: () => const Center(child: CircularProgressIndicator(color: Colors.white)),
          error: (_, _) => const Center(child: Icon(Icons.broken_image_outlined, color: Colors.white70, size: 48)),
          data: (file) => InteractiveViewer(
            transformationController: i == _at ? _zoom : null,
            maxScale: 5,
            child: Center(
              child: Image.memory(
                file.bytes,
                semanticLabel: widget.photos[i].kindLabel,
                errorBuilder: (_, _, _) => const Icon(Icons.broken_image_outlined, color: Colors.white70, size: 48),
              ),
            ),
          ),
        ),
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Text(
            [
              photo.kindLabel,
              if ((photo.caption ?? '').isNotEmpty) photo.caption!,
              if (photo.by != null) photo.by!,
              f.date(photo.at?.substring(0, 10)),
            ].join(' · '),
            textAlign: TextAlign.center,
            maxLines: 3,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(color: Colors.white),
          ),
        ),
      ),
    );
  }
}
