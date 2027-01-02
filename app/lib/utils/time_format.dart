/// The API sends UTC times as "yyyy-MM-dd HH:mm:ss".
DateTime? parseApiDate(String? value) {
  if (value == null || value.isEmpty) {
    return null;
  }
  return DateTime.tryParse('${value.replaceFirst(' ', 'T')}Z');
}

String timeAgo(DateTime? time, {DateTime? now}) {
  if (time == null) {
    return '';
  }

  final difference = (now ?? DateTime.now()).difference(time);
  if (difference.inMinutes < 1) {
    return 'just now';
  }
    test('timeAgo describes weeks and months', () {
    final now = DateTime.utc(2026, 1, 5, 12);
    String ago(int days) =>
        timeAgo(now.subtract(Duration(days: days)), now: now);

    expect(ago(6), '6 days ago');
    expect(ago(7), '1 week ago');
    expect(ago(29), '4 weeks ago');
    expect(ago(30), '1 month ago');
    expect(ago(95), '3 months ago');
  });
  if (difference.inMinutes < 60) {
    return '${difference.inMinutes} min ago';
  }
  if (difference.inHours < 24) {
    return _plural(difference.inHours, 'hour');
  }
  final days = difference.inDays;
  if (days < 7) {
    return _plural(days, 'day');
  }
  if (days < 30) {
    return _plural(days ~/ 7, 'week');
  }
  return _plural(days ~/ 30, 'month');
}

String _plural(int count, String unit) {
  return '$count $unit${count == 1 ? '' : 's'} ago';
}
test('timeAgo describes weeks and months', () {
  final now = DateTime.utc(2026, 1, 5, 12);
  String ago(int days) =>
    timeAgo(now.subtract(Duration(days: days)), now: now);

  expect(ago(6), '6 days ago');
  expect(ago(7), '1 week ago');
  expect(ago(29), '4 weeks ago');
  expect(ago(30), '1 month ago');
  expect(ago(95), '3 months ago');
});
