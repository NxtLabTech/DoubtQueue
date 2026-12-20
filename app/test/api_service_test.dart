import 'dart:async';
import 'dart:convert';

import 'package:doubtqueue/services/api_service.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

void main() {
  const baseUrl = 'http://test.local';
  final sessionJson = {
    'id': 2,
    'title': 'PHP Basics',
    'mentor_name': 'Priya',
    'status': 'OPEN',
    'waiting_count': 1,
  };
  final doubtJson = {
    'id': 8,
    'session_id': 2,
    'student_name': 'Asha',
    'student_email': 'asha@example.com',
    'topic': 'Arrays',
    'question': 'How do I loop?',
    'status': 'WAITING',
    'position': 1,
  };

  test('getSessions returns sessions from the API', () async {
    final client = MockClient((request) async {
      expect(request.url.toString(), '$baseUrl/api/sessions?status=OPEN');
      return http.Response(
        jsonEncode([
          {
            'id': 1,
            'title': 'PHP Basics Doubt Session',
            'mentor_name': 'Priya',
            'status': 'OPEN',
            'waiting_count': 5,
          },
        ]),
        200,
      );
    });
    final api = ApiService(client, baseUrl: baseUrl);

    final sessions = await api.getSessions(status: 'OPEN');

    expect(sessions, hasLength(1));
    expect(sessions.first.title, 'PHP Basics Doubt Session');
    expect(sessions.first.waitingCount, 5);
  });

  test('a network failure throws a friendly message', () async {
    final client = MockClient((request) async {
      throw http.ClientException('connection refused');
    });
    final api = ApiService(client, baseUrl: baseUrl);

    expect(
      api.getSessions(),
      throwsA(
        isA<ApiException>().having(
          (e) => e.message,
          'message',
          contains('Could not reach the server'),
        ),
      ),
    );
  });

  test('getSessions without a status asks for every session', () async {
    final client = MockClient((request) async {
      expect(request.url.toString(), '$baseUrl/api/sessions');
      return http.Response('[]', 200);
    });
    final api = ApiService(client, baseUrl: baseUrl);

    expect(await api.getSessions(), isEmpty);
  });

  test('trailing slashes are removed from the base URL', () async {
    final client = MockClient((request) async {
      expect(request.url.toString(), '$baseUrl/api/sessions');
      return http.Response('[]', 200);
    });
    final api = ApiService(client, baseUrl: '$baseUrl///');

    expect(await api.getSessions(), isEmpty);
  });

  test('a slow request throws a timeout message', () async {
    final neverCompletes = Completer<http.Response>();
    final client = MockClient((request) => neverCompletes.future);
    final api = ApiService(
      client,
      baseUrl: baseUrl,
      requestTimeout: const Duration(milliseconds: 20),
    );

    expect(
      api.getSessions(),
      throwsA(
        isA<ApiException>().having(
          (e) => e.message,
          'message',
          contains('too long'),
        ),
      ),
    );
  });

  test('a slow response body is covered by the request timeout', () async {
    final controller = StreamController<List<int>>();
    addTearDown(controller.close);
    final client = _SlowBodyClient(controller.stream);
    final api = ApiService(
      client,
      baseUrl: baseUrl,
      requestTimeout: const Duration(milliseconds: 20),
    );

    expect(
      api.getSessions(),
      throwsA(
        isA<ApiException>().having(
          (e) => e.message,
          'message',
          contains('too long'),
        ),
      ),
    );
  });

  test('a 409 response throws an exception with the API message', () async {
    final client = MockClient((request) async {
      return http.Response(
        jsonEncode({'status': 409, 'message': 'Session with id 2 is closed'}),
        409,
      );
    });
    final api = ApiService(client, baseUrl: baseUrl);

    expect(
      api.joinSession(
        2,
        name: 'Asha',
        email: 'asha@example.com',
        topic: 'Arrays',
        question: 'How do I loop?',
      ),
      throwsA(
        isA<ApiException>().having(
          (e) => e.message,
          'message',
          contains('Session with id 2 is closed'),
        ),
      ),
    );
  });

  test('createSession posts the session fields', () async {
    final client = MockClient((request) async {
      expect(request.method, 'POST');
      expect(request.url.toString(), '$baseUrl/api/sessions');
      expect(jsonDecode(request.body), {
        'title': 'PHP Basics',
        'mentor_name': 'Priya',
      });
      return http.Response(jsonEncode(sessionJson), 201);
    });

    final session = await ApiService(
      client,
      baseUrl: baseUrl,
    ).createSession('PHP Basics', 'Priya');

    expect(session.id, 2);
    expect(session.mentorName, 'Priya');
  });

  test('closeSession sends PATCH and parses the session', () async {
    final client = MockClient((request) async {
      expect(request.method, 'PATCH');
      expect(request.url.toString(), '$baseUrl/api/sessions/2/close');
      return http.Response(
        jsonEncode({...sessionJson, 'status': 'CLOSED'}),
        200,
      );
    });

    final session = await ApiService(client, baseUrl: baseUrl).closeSession(2);

    expect(session.status, 'CLOSED');
  });

  test(
    'joinSession posts student details and parses the queue position',
    () async {
      final client = MockClient((request) async {
        expect(request.method, 'POST');
        expect(request.url.toString(), '$baseUrl/api/sessions/2/doubts');
        expect(jsonDecode(request.body), {
          'student_name': 'Asha',
          'student_email': 'asha@example.com',
          'topic': 'Arrays',
          'question': 'How do I loop?',
        });
        return http.Response(jsonEncode(doubtJson), 201);
      });

      final doubt = await ApiService(client, baseUrl: baseUrl).joinSession(
        2,
        name: 'Asha',
        email: 'asha@example.com',
        topic: 'Arrays',
        question: 'How do I loop?',
      );

      expect(doubt.id, 8);
      expect(doubt.position, 1);
    },
  );

  test('getQueue returns the waiting doubts', () async {
    final client = MockClient((request) async {
      expect(request.method, 'GET');
      expect(request.url.toString(), '$baseUrl/api/sessions/2/queue');
      return http.Response(jsonEncode([doubtJson]), 200);
    });

    final queue = await ApiService(client, baseUrl: baseUrl).getQueue(2);

    expect(queue, hasLength(1));
    expect(queue.single.studentName, 'Asha');
  });

  test('takeNext sends POST and parses the active doubt', () async {
    final client = MockClient((request) async {
      expect(request.method, 'POST');
      expect(request.url.toString(), '$baseUrl/api/sessions/2/next');
      return http.Response(
        jsonEncode({...doubtJson, 'status': 'IN_PROGRESS', 'position': null}),
        200,
      );
    });

    final doubt = await ApiService(client, baseUrl: baseUrl).takeNext(2);

    expect(doubt.status, 'IN_PROGRESS');
    expect(doubt.position, isNull);
  });

  test('getStats returns integer counts', () async {
    final client = MockClient((request) async {
      expect(request.method, 'GET');
      expect(request.url.toString(), '$baseUrl/api/sessions/2/stats');
      return http.Response(
        jsonEncode({'WAITING': 2, 'IN_PROGRESS': 1, 'SOLVED': 3, 'SKIPPED': 0}),
        200,
      );
    });

    final stats = await ApiService(client, baseUrl: baseUrl).getStats(2);

    expect(stats['WAITING'], 2);
    expect(stats['SOLVED'], 3);
  });

  test('getDoubt returns a doubt by id', () async {
    final client = MockClient((request) async {
      expect(request.method, 'GET');
      expect(request.url.toString(), '$baseUrl/api/doubts/8');
      return http.Response(jsonEncode(doubtJson), 200);
    });

    final doubt = await ApiService(client, baseUrl: baseUrl).getDoubt(8);

    expect(doubt.id, 8);
  });

  test('markSolved sends PATCH and parses the updated doubt', () async {
    final client = MockClient((request) async {
      expect(request.method, 'PATCH');
      expect(request.url.toString(), '$baseUrl/api/doubts/8/solved');
      return http.Response(
        jsonEncode({...doubtJson, 'status': 'SOLVED', 'position': null}),
        200,
      );
    });

    final doubt = await ApiService(client, baseUrl: baseUrl).markSolved(8);

    expect(doubt.status, 'SOLVED');
  });

  test('markSkipped sends PATCH and parses the updated doubt', () async {
    final client = MockClient((request) async {
      expect(request.method, 'PATCH');
      expect(request.url.toString(), '$baseUrl/api/doubts/8/skipped');
      return http.Response(
        jsonEncode({...doubtJson, 'status': 'SKIPPED', 'position': null}),
        200,
      );
    });

    final doubt = await ApiService(client, baseUrl: baseUrl).markSkipped(8);

    expect(doubt.status, 'SKIPPED');
  });

  test('getCurrentDoubt returns null when no student is active', () async {
    final client = MockClient((request) async {
      expect(request.url.path, '/api/sessions/2/current');
      return http.Response('null', 200);
    });

    expect(
      await ApiService(client, baseUrl: baseUrl).getCurrentDoubt(2),
      isNull,
    );
  });

  test('mentor requests include the configured bearer token', () async {
    final client = MockClient((request) async {
      expect(request.headers['Authorization'], 'Bearer mentor-secret');
      return http.Response(jsonEncode({'WAITING': 0}), 200);
    });
    final api = ApiService(client, baseUrl: baseUrl)
      ..setMentorToken('mentor-secret');

    expect(await api.getStats(2), {'WAITING': 0});
  });

  test(
    'verifyMentorToken checks the protected verification endpoint',
    () async {
      final client = MockClient((request) async {
        expect(request.url.path, '/api/mentor/verify');
        expect(request.headers['Authorization'], 'Bearer mentor-secret');
        return http.Response(jsonEncode({'authenticated': true}), 200);
      });
      final api = ApiService(client, baseUrl: baseUrl)
        ..setMentorToken('mentor-secret');

      await expectLater(api.verifyMentorToken(), completes);
    },
  );

  test('malformed success response becomes an ApiException', () async {
    final client = MockClient((request) async => http.Response('<html>', 200));

    expect(
      ApiService(client, baseUrl: baseUrl).getSessions(),
      throwsA(isA<ApiException>()),
    );
  });

  test('unexpected JSON fields become an ApiException', () async {
    final client = MockClient(
      (request) async => http.Response(
        jsonEncode([
          {'id': 'not-an-int'},
        ]),
        200,
      ),
    );

    expect(
      ApiService(client, baseUrl: baseUrl).getSessions(),
      throwsA(isA<ApiException>()),
    );
  });
}

class _SlowBodyClient extends http.BaseClient {
  _SlowBodyClient(this.body);

  final Stream<List<int>> body;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    return http.StreamedResponse(body, 200);
  }
}
