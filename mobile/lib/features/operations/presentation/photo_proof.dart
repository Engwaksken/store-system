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
          const Expanded(child: SectionTitle('Photos')),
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
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final photo in p.photos)
                SizedBox(
                  width: 150,
                  child: Card(
                    clipBehavior: Clip.antiAlias,
                    margin: EdgeInsets.zero,
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      SizedBox(height: 110, width: double.infinity, child: _Thumb(photo: photo)),
                      Padding(
                        padding: const EdgeInsets.all(6),
                        child: Text(
                          '${photo.kindLabel}\n${photo.by ?? ''} · ${f.date(photo.at?.substring(0, 10))}',
                          style: Theme.of(context).textTheme.bodySmall,
                          maxLines: 3,
                        ),
                      ),
                    ]),
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

class _Thumb extends ConsumerWidget {
  const _Thumb({required this.photo});
  final DocPhoto photo;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!photo.isImage) return const Center(child: Icon(Icons.picture_as_pdf_outlined, size: 36));
    final async = ref.watch(photoBytesProvider(photo.url));
    return async.when(
      loading: () => const Center(child: CircularProgressIndicator(strokeWidth: 2)),
      error: (_, _) => const Center(child: Icon(Icons.broken_image_outlined)),
      data: (file) => Semantics(
        label: photo.kindLabel,
        image: true,
        child: InkWell(
          onTap: () => showDialog<void>(
            context: context,
            builder: (_) => Dialog(child: InteractiveViewer(child: Image.memory(file.bytes))),
          ),
          child: Image.memory(file.bytes, fit: BoxFit.cover, errorBuilder: (_, _, _) => const Icon(Icons.broken_image_outlined)),
        ),
      ),
    );
  }
}
