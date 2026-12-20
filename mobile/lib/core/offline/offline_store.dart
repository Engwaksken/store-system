import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:path_provider/path_provider.dart';

/// Where the outbox and the saved screens live on the phone: the app's private support folder, never shared storage.
abstract class OfflineStore {
  Future<String?> read(String name);
  Future<void> write(String name, String data);
  Future<void> delete(String name);

  /// Copies a picked photo out of the picker's temporary folder so it survives until it is sent; returns its new path.
  Future<String> keep(String sourcePath, String name);
  Future<void> deleteFile(String path);
}

class FileOfflineStore implements OfflineStore {
  Directory? _dir;

  Future<Directory> _root() async {
    if (_dir != null) return _dir!;
    final d = Directory('${(await getApplicationSupportDirectory()).path}${Platform.pathSeparator}offline');
    if (!await d.exists()) await d.create(recursive: true);
    return _dir = d;
  }

  Future<File> _file(String name) async => File('${(await _root()).path}${Platform.pathSeparator}$name');

  @override
  Future<String?> read(String name) async {
    final f = await _file(name);
    return await f.exists() ? f.readAsString() : null;
  }

  @override
  Future<void> write(String name, String data) async {
    // Write then rename, so a crash mid-write never leaves half a file.
    final f = await _file(name);
    final tmp = File('${f.path}.tmp');
    await tmp.writeAsString(data, flush: true);
    await tmp.rename(f.path);
  }

  @override
  Future<void> delete(String name) async {
    final f = await _file(name);
    if (await f.exists()) await f.delete();
  }

  @override
  Future<String> keep(String sourcePath, String name) async {
    final photos = Directory('${(await _root()).path}${Platform.pathSeparator}photos');
    if (!await photos.exists()) await photos.create();
    final target = '${photos.path}${Platform.pathSeparator}${DateTime.now().microsecondsSinceEpoch}-$name';
    await File(sourcePath).copy(target);
    return target;
  }

  @override
  Future<void> deleteFile(String path) async {
    final f = File(path);
    if (await f.exists()) await f.delete();
  }
}

/// In memory, for tests.
class MemoryOfflineStore implements OfflineStore {
  final files = <String, String>{};

  @override
  Future<String?> read(String name) async => files[name];
  @override
  Future<void> write(String name, String data) async => files[name] = data;
  @override
  Future<void> delete(String name) async => files.remove(name);
  @override
  Future<String> keep(String sourcePath, String name) async => sourcePath;
  @override
  Future<void> deleteFile(String path) async {}
}

final offlineStoreProvider = Provider<OfflineStore>((ref) => FileOfflineStore());
