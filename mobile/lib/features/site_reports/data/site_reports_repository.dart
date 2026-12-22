import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/json.dart';
import '../../../core/api/paginated.dart';
import '../../../core/api/providers.dart';
import '../../../core/api/refs.dart';
import '../../../core/offline/outbox.dart';
import '../../../core/util/data_revision.dart';
import '../../operations/presentation/photo_proof.dart';
import '../domain/site_report_models.dart';

/// Site reports (docs/API.md, "Site reports").
class SiteReportsRepository {
  SiteReportsRepository(this._api, [this._outbox]);
  final ApiClient _api;
  final Outbox? _outbox;

  Future<Paginated<SiteReportSummary>> list({int page = 1, String? type, String? status, String? q}) async => Paginated.fromJson(
    await _api.get('/site-reports', query: {'page': page, 'type': type, 'status': status, 'q': q}),
    SiteReportSummary.fromJson,
  );

  Future<SiteReport> detail(int id) async => _report(await _api.get('/site-reports/$id'));

  Future<List<CodedRef>> projects() async => asList((await _api.get('/site-reports/options'))['projects'], CodedRef.fromJson);

  Future<SiteReportForm> form({required int projectId, required String type, required String date}) async => SiteReportForm.fromJson(
    asMap((await _api.get('/site-reports/options', query: {'project_id': projectId, 'type': type, 'date': date}))['form']),
  );

  /// Saves a new report with its photos and, with [submit], submits it. With no signal it waits in the outbox
  /// ([SavedOffline]). The second value says why it stayed a draft, or null.
  Future<(SiteReport, String?)> create({
    required CodedRef project,
    required String type,
    required String date,
    required Json content,
    required List<(String, PickedPhoto)> photos,
    required bool submit,
    required String idempotencyKey,
  }) async {
    final body = <String, dynamic>{
      'project_id': project.id,
      'type': type,
      'date': date,
      ...content,
      'submit': submit ? 1 : 0,
      'idempotency_key': idempotencyKey,
    };
    try {
      final Json json;
      if (photos.isEmpty) {
        json = await _api.post('/site-reports', body: body);
      } else {
        final form = <String, dynamic>{...body};
        for (final (kind, photo) in photos) {
          ((form['photos_$kind'] ??= <MultipartFile>[]) as List<MultipartFile>).add(await photo.toMultipart());
        }
        json = await _api.postMultipart('/site-reports', FormData.fromMap(form, ListFormat.multiCompatible));
      }
      return (_report(json), asStringOrNull(json['submit_error']));
    } catch (e) {
      if (_outbox == null || !isUnreachable(e)) rethrow;
      throw SavedOffline(
        await _outbox.add(
          kind: 'site_report',
          title: 'Site report ${project.code}, $date',
          path: '/site-reports',
          body: {...body, 'offline': 1},
          photos: [for (final (kind, p) in photos) OutboxPhoto(field: 'photos_$kind', path: p.path, name: p.name)],
        ),
      );
    }
  }

  Future<SiteReport> update(int id, Json content, {required String? seenAt}) async =>
      _report(await _api.put('/site-reports/$id', body: {...content, 'seen_at': seenAt}));

  Future<SiteReport> submit(int id) async => _report(await _api.post('/site-reports/$id/submit'));

  Future<SiteReport> review(int id, {required bool accept, String? comment, required String? seenAt}) async => _report(
    await _api.post('/site-reports/$id/review', body: {
      'decision': accept ? 'accepted' : 'returned',
      if (comment != null && comment.isNotEmpty) 'comment': comment,
      'seen_at': seenAt,
    }),
  );

  Future<SiteReport> send(int id, {String? summary, required String? seenAt}) async => _report(
    await _api.post('/site-reports/$id/send', body: {
      if (summary != null && summary.isNotEmpty) 'manager_summary': summary,
      'seen_at': seenAt,
    }),
  );

  Future<void> delete(int id) => _api.delete('/site-reports/$id');

  Future<DownloadedFile> pdf(int id) => _api.download('/site-reports/$id/pdf');

  static SiteReport _report(Json json) => SiteReport.fromJson(asMap(json['data']));
}

final siteReportsRepositoryProvider = Provider<SiteReportsRepository>(
  (ref) => SiteReportsRepository(ref.watch(apiClientProvider), ref.read(outboxProvider.notifier)),
);

final siteReportProvider = FutureProvider.autoDispose.family<SiteReport, int>((ref, id) {
  ref.watch(dataRevisionProvider);
  return ref.watch(siteReportsRepositoryProvider).detail(id);
});

final siteReportProjectsProvider = FutureProvider.autoDispose<List<CodedRef>>(
  (ref) => ref.watch(siteReportsRepositoryProvider).projects(),
);

typedef SiteReportKey = ({int projectId, String type, String date});

final siteReportFormProvider = FutureProvider.autoDispose.family<SiteReportForm, SiteReportKey>(
  (ref, k) => ref.watch(siteReportsRepositoryProvider).form(projectId: k.projectId, type: k.type, date: k.date),
);
