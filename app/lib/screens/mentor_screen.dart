import 'package:flutter/material.dart';

import '../models/doubt.dart';
import '../models/session.dart';
import '../services/api_service.dart';
import '../theme/app_theme.dart';
import '../widgets/confirm_dialog.dart';
import '../widgets/content_width.dart';
import '../widgets/create_session_card.dart';
import '../widgets/current_doubt_card.dart';
import '../widgets/queue_item_card.dart';
import '../widgets/section_header.dart';
import '../widgets/state_views.dart';
import '../widgets/stats_row.dart';
import '../widgets/status_badge.dart';

class MentorScreen extends StatefulWidget {
  const MentorScreen({super.key, required this.api});

  final ApiService api;

  @override
  State<MentorScreen> createState() => _MentorScreenState();
}

class _MentorScreenState extends State<MentorScreen> {
  List<Session> _sessions = [];
  int? _selectedId;
  List<Doubt> _queue = [];
  Map<String, int> _stats = {};
  Doubt? _current;
  bool _loading = true;
  bool _busy = false;
  bool _authRequired = false;
  String? _loadError;
  String? _actionError;
  String? _notice;
  final _tokenController = TextEditingController();

  Session? get _selected {
    for (final session in _sessions) {
      if (session.id == _selectedId) return session;
    }
    return null;
  }

  @override
  void dispose() {
    _tokenController.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _loadFirstTime();
  }

  Future<void> _loadFirstTime() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      await _loadSessions();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _loadError = e.message;
        _authRequired = e.statusCode == 401;
      });
    }
    if (!mounted) return;
    setState(() {
      _loading = false;
      if (_loadError == null) _authRequired = false;
    });
  }

  Future<void> _run(Future<void> Function() action) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _actionError = null;
      _notice = null;
    });
    try {
      await action();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _actionError = e.message;
        _authRequired = e.statusCode == 401;
      });
    }
    if (!mounted) return;
    setState(() => _busy = false);
  }

  Future<void> _loadSessions({int? selectId}) async {
    final sessions = await widget.api.getSessions(status: 'OPEN');
    final wanted = selectId ?? _selectedId;
    final stillOpen = sessions.any((s) => s.id == wanted);
    if (!mounted) return;
    setState(() {
      _sessions = sessions;
      _selectedId = stillOpen ? wanted : null;
      if (!stillOpen) {
        _current = null;
        _queue = [];
        _stats = {};
      }
    });
    if (stillOpen) {
      await _loadDetails();
    }
  }

  Future<void> _loadDetails() async {
    final id = _selectedId;
    if (id == null) return;
    final queue = await widget.api.getQueue(id);
    final stats = await widget.api.getStats(id);
    final current = await widget.api.getCurrentDoubt(id);
    if (!mounted) return;
    setState(() {
      _queue = queue;
      _stats = stats;
      _current = current;
      _authRequired = false;
    });
  }

  Future<void> _createSession(String title, String mentorName) async {
    final Session session;
    try {
      session = await widget.api.createSession(title, mentorName);
    } on ApiException catch (e) {
      if (mounted && e.statusCode == 401) {
        setState(() => _authRequired = true);
      }
      rethrow;
    }
    if (!mounted) return;
    setState(() => _current = null);
    await _loadSessions(selectId: session.id);
  }

  Future<void> _selectSession(int? id) async {
    if (id == null || id == _selectedId) return;
    setState(() {
      _selectedId = id;
      _current = null;
      _queue = [];
      _stats = {};
    });
    await _run(_loadDetails);
  }

  Future<void> _takeNext() async {
    final sessionId = _selectedId;
    if (sessionId == null || _current != null) return;
    await _run(() async {
      final doubt = await widget.api.takeNext(sessionId);
      if (!mounted) return;
      setState(() {
        _current = doubt;
        _notice = '${doubt.studentName} is now being helped.';
      });
      await _loadDetails();
    });
  }

  Future<void> _markSolved() async {
    final current = _current;
    if (current == null) return;
    await _run(() async {
      await widget.api.markSolved(current.id);
      if (!mounted) return;
      setState(() {
        _current = null;
        _notice = 'Doubt marked as solved.';
      });
      await _loadDetails();
    });
  }

  Future<void> _skip() async {
    final current = _current;
    if (current == null) return;
    final confirmed = await confirmAction(
      context,
      title: 'Skip this doubt?',
      message: 'The student will see that their doubt was skipped.',
      confirmLabel: 'Skip doubt',
    );
    if (!confirmed || !mounted) return;

    await _run(() async {
      await widget.api.markSkipped(current.id);
      if (!mounted) return;
      setState(() {
        _current = null;
        _notice = 'Doubt marked as skipped.';
      });
      await _loadDetails();
    });
  }

  Future<void> _closeSession() async {
    final session = _selected;
    final sessionId = _selectedId;
    if (session == null || sessionId == null) return;
    final confirmed = await confirmAction(
      context,
      title: 'Close this session?',
      message: 'Students will not be able to join it any more.',
      confirmLabel: 'Close session',
    );
    if (!confirmed || !mounted) return;

    final title = session.title;
    await _run(() async {
      await widget.api.closeSession(sessionId);
      if (!mounted) return;
      setState(() => _current = null);
      await _loadSessions();
      if (!mounted) return;
      setState(() => _notice = '$title was closed.');
    });
  }

  Future<void> _submitMentorToken() async {
    final token = _tokenController.text.trim();
    if (_loading || token.isEmpty) return;
    widget.api.setMentorToken(token);
    setState(() {
      _loading = true;
      _loadError = null;
      _actionError = null;
    });
    try {
      await widget.api.verifyMentorToken();
      if (!mounted) return;
      await _loadFirstTime();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadError = e.message;
        _authRequired = e.statusCode == 401;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Mentor dashboard'),
        actions: [
          IconButton(
            onPressed: _busy || _loading ? null : () => _run(_loadSessions),
            icon: const Icon(Icons.refresh),
            tooltip: 'Refresh',
          ),
        ],
      ),
      body: ContentWidth(child: _buildBody()),
    );
  }

  Widget _buildBody() {
    if (_loading) {
      return const LoadingView(message: 'Loading dashboard...');
    }
    if (_loadError != null && !_authRequired) {
      return ErrorView(message: _loadError!, onRetry: _loadFirstTime);
    }

    return ListView(
      padding: const EdgeInsets.all(pagePadding),
      children: [
        Text(
          'Start a session, then take students from the queue one by one.',
          style: Theme.of(context).textTheme.bodyLarge,
        ),
        const SizedBox(height: itemGap),
        SizedBox(
          height: 4,
          child: _busy ? const LinearProgressIndicator() : null,
        ),
        if (_actionError != null) ...[
          ErrorBanner(message: _actionError!),
          const SizedBox(height: itemGap),
        ],
        if (_notice != null) ...[
          SuccessBanner(message: _notice!),
          const SizedBox(height: itemGap),
        ],
        if (_authRequired) ...[
          _buildMentorAccessCard(),
          const SizedBox(height: itemGap),
        ],
        const SizedBox(height: itemGap),
        Card(
          clipBehavior: Clip.antiAlias,
          child: ExpansionTile(
            initiallyExpanded: _selected == null,
            maintainState: true,
            title: const Text('Start a session'),
            subtitle: Text(
              _selected == null
                  ? 'Create a new mentor queue'
                  : 'Collapse this form while a session is open',
            ),
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                child: CreateSessionCard(onCreate: _createSession),
              ),
            ],
          ),
        ),
        const SizedBox(height: sectionGap),
        ..._buildSessionSection(),
      ],
    );
  }

  Widget _buildMentorAccessCard() {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Mentor access',
              style: Theme.of(context).textTheme.titleMedium,
            ),
            const SizedBox(height: 8),
            const Text('Enter the mentor token configured on the backend.'),
            if (_loadError != null) ...[
              const SizedBox(height: 12),
              ErrorBanner(message: _loadError!),
            ],
            const SizedBox(height: 12),
            TextField(
              controller: _tokenController,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Mentor token'),
              onSubmitted: (_) => _submitMentorToken(),
            ),
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: _loading ? null : _submitMentorToken,
                child: const Text('Continue'),
              ),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _buildSessionSection() {
    final session = _selected;

    return [
      const SectionHeader(title: 'Session'),
      const SizedBox(height: itemGap),
      if (_sessions.isEmpty)
        const Card(
          child: EmptyView(
            icon: Icons.event_busy,
            title: 'No open sessions',
            message: 'Start a session above to open a queue for students.',
          ),
        )
      else
        _buildSessionPicker(),
      if (session != null) ...[
        const SizedBox(height: sectionGap),
        const SectionHeader(title: 'Statistics'),
        const SizedBox(height: itemGap),
        StatsRow(stats: _stats),
        const SizedBox(height: sectionGap),
        ..._buildCurrentSection(),
        const SizedBox(height: sectionGap),
        ..._buildQueueSection(),
      ],
    ];
  }

  Widget _buildSessionPicker() {
    final session = _selected;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            InputDecorator(
              decoration: const InputDecoration(labelText: 'Open session'),
              child: DropdownButtonHideUnderline(
                child: DropdownButton<int>(
                  value: _selectedId,
                  isExpanded: true,
                  hint: const Text('Select a session'),
                  items: [
                    for (final item in _sessions)
                      DropdownMenuItem(
                        value: item.id,
                        child: Text(
                          '${item.title} (${item.mentorName})',
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                  ],
                  onChanged: _busy ? null : _selectSession,
                ),
              ),
            ),
            if (session != null) ...[
              const SizedBox(height: 16),
              Wrap(
                spacing: 12,
                runSpacing: 12,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  StatusBadge(status: session.status),
                  OutlinedButton.icon(
                    onPressed: _busy ? null : _closeSession,
                    icon: const Icon(Icons.lock_outline),
                    label: const Text('Close session'),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }

  List<Widget> _buildCurrentSection() {
    final current = _current;

    return [
      const SectionHeader(title: 'Current doubt'),
      const SizedBox(height: itemGap),
      if (current != null)
        CurrentDoubtCard(
          doubt: current,
          busy: _busy,
          onSolved: _markSolved,
          onSkipped: _skip,
        )
      else
        _buildNoCurrentDoubt(),
    ];
  }

  Widget _buildNoCurrentDoubt() {
    final hasWaiting = _queue.isNotEmpty;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            const EmptyView(
              icon: Icons.support_agent,
              title: 'No doubt is currently in progress.',
              message: 'Take the next student when you are ready.',
            ),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: _busy || !hasWaiting ? null : _takeNext,
                icon: const Icon(Icons.arrow_forward),
                label: const Text('Take next student'),
              ),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _buildQueueSection() {
    return [
      SectionHeader(
        title: 'Waiting queue',
        subtitle: '${_queue.length} waiting',
        trailing: TextButton.icon(
          onPressed: _busy ? null : () => _run(_loadDetails),
          icon: const Icon(Icons.refresh),
          label: const Text('Refresh'),
        ),
      ),
      const SizedBox(height: itemGap),
      if (_queue.isEmpty)
        const Card(
          child: EmptyView(
            icon: Icons.groups_outlined,
            title: 'No students are waiting.',
            message: 'New questions will appear here when students join.',
          ),
        )
      else
        for (var i = 0; i < _queue.length; i++) ...[
          QueueItemCard(position: i + 1, doubt: _queue[i]),
          const SizedBox(height: itemGap),
        ],
    ];
  }
}
