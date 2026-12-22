import '../../../core/api/json.dart';
import '../../requests/domain/request_models.dart';

class DashboardCard {
  const DashboardCard({required this.key, required this.label, required this.value, required this.tone});
  final String key;
  final String label;

  /// Usually an integer count; kept as the raw JSON value (int or decimal
  /// string) so the UI can format it appropriately.
  final Object? value;

  /// `navy | gold | bad | ok | ""`.
  final String tone;

  bool get isZero => value is num ? value == 0 : num.tryParse('${value ?? ''}') == 0;

  static const _tasks = {
    'awaiting_me',
    'ready_to_issue',
    'prs_to_approve',
    'pos_to_approve',
    'counts_to_approve',
    'transfers_to_receive',
    'pos_to_receive',
    'claims_awaiting',
    'claims_unpaid',
    'site_reports_to_review',
  };

  /// Work without a screen in this app.
  bool get opensWebsite => key == 'counts_to_approve';

  /// Counts work that this person has to do, rather than a figure to read.
  bool get isTask => _tasks.contains(key);

  factory DashboardCard.fromJson(Json json) => DashboardCard(
        key: asString(json['key']),
        label: asString(json['label']),
        value: json['value'],
        tone: asString(json['tone']),
      );
}

class Dashboard {
  const Dashboard({required this.cards, required this.awaitingMe, required this.unreadNotifications});
  final List<DashboardCard> cards;
  final List<RequestSummary> awaitingMe;
  final int unreadNotifications;

  /// Work waiting for this person; kinds with nothing waiting are left out.
  List<DashboardCard> get todo => cards.where((c) => c.isTask && c.value != null && !c.isZero).toList();
  List<DashboardCard> get figures => cards.where((c) => !c.isTask).toList();

  factory Dashboard.fromJson(Json json) => Dashboard(
        cards: asList(json['cards'], DashboardCard.fromJson),
        awaitingMe: asList(json['awaiting_me'], RequestSummary.fromJson),
        unreadNotifications: asInt(json['unread_notifications']),
      );
}
