import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/providers.dart';
import '../../../core/util/data_revision.dart';
import '../../auth/data/auth_controller.dart';
import '../domain/report_models.dart';

/// Periods offered on the Reports screen, in days.
const reportPeriods = <(int, String)>[(7, '7 days'), (30, '30 days'), (90, '90 days'), (365, '12 months')];

/// `GET /reports?days=N`: chart-ready summaries filtered to what the user may see.
final reportSummaryProvider = FutureProvider.autoDispose.family<ReportSummary, int>((ref, days) async {
  ref.watch(currentUserProvider.select((u) => u?.id));
  ref.watch(dataRevisionProvider);
  final json = await ref.watch(apiClientProvider).get('/reports', query: {'days': days});
  return ReportSummary.fromJson(json);
});

class ReportPeriodNotifier extends Notifier<int> {
  @override
  int build() => 30;

  void set(int days) => state = days;
}

/// The period picked on the Reports screen.
final reportPeriodProvider = NotifierProvider<ReportPeriodNotifier, int>(ReportPeriodNotifier.new);

/// `GET /reports/catalog`: the full reports this user may open, grouped as on the web.
final reportCatalogProvider = FutureProvider.autoDispose<ReportCatalog>((ref) async {
  ref.watch(currentUserProvider.select((u) => u?.id));
  final json = await ref.watch(apiClientProvider).get('/reports/catalog');
  return ReportCatalog.fromJson(json);
});

/// Which report, and the project it is narrowed to (null = all the user may see).
typedef ReportQuery = ({String key, int? projectId});

/// `GET /reports/{key}`: rows, totals, figures and chart from the same definition as the web page.
final reportTableProvider = FutureProvider.autoDispose.family<ReportTable, ReportQuery>((ref, q) async {
  ref.watch(currentUserProvider.select((u) => u?.id));
  ref.watch(dataRevisionProvider);
  final json = await ref
      .watch(apiClientProvider)
      .get('/reports/${q.key}', query: {if (q.projectId != null) 'project_id': q.projectId});
  return ReportTable.fromJson(json);
});

/// The report as a file (pdf | xlsx | csv), the same file the web page exports.
Future<DownloadedFile> downloadReport(ApiClient api, ReportTable report, String format, {int? projectId}) =>
    api.download(
      Uri(
        path: report.exportPath,
        queryParameters: {'format': format, if (projectId != null) 'project_id': '$projectId'},
      ).toString(),
    );
