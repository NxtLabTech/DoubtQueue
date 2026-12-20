import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import '../config.dart';
import '../models/doubt.dart';
import '../models/session.dart';

class ApiException implements Exception {
  const ApiException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  @override
  String toString() => message;
}

class ApiService {
  ApiService(
    this._client, {
    String baseUrl = apiBaseUrl,
    this.requestTimeout = const Duration(seconds: 15),
  }) : baseUrl = baseUrl.replaceFirst(RegExp(r'/*$'), '') {
    final uri = Uri.tryParse(this.baseUrl);
    if (kReleaseMode &&
        (uri == null || uri.scheme != 'https' || uri.host.isEmpty)) {
      throw StateError('Release builds require an HTTPS API_BASE_URL.');
    }
  }

  final http.Client _client;
  final String baseUrl;
  final Duration requestTimeout;
  String? _mentorToken;

  void setMentorToken(String? token) {
    final trimmed = token?.trim();
    _mentorToken = trimmed == null || trimmed.isEmpty ? null : trimmed;
  }

  Future<void> verifyMentorToken() async {
    final data = _expectObject(
      await _send('GET', '/api/mentor/verify', mentorOnly: true),
    );
    if (data['authenticated'] != true) {
      throw const ApiException('The mentor token could not be verified.');
    }
  }

  Future<List<Session>> getSessions({String? status}) async {
    final query = status == null
        ? ''
        : '?${Uri(queryParameters: {'status': status}).query}';
    final data = _expectList(await _send('GET', '/api/sessions$query'));
    return data
        .map((item) => _parse(() => Session.fromJson(_expectObject(item))))
        .toList();
  }

  Future<Session> createSession(String title, String mentorName) async {
    final data = await _send(
      'POST',
      '/api/sessions',
      body: {'title': title, 'mentor_name': mentorName},
      mentorOnly: true,
    );
    return _parse(() => Session.fromJson(_expectObject(data)));
  }

  Future<Session> closeSession(int sessionId) async {
    final data = await _send(
      'PATCH',
      '/api/sessions/$sessionId/close',
      mentorOnly: true,
    );
    return _parse(() => Session.fromJson(_expectObject(data)));
  }

  Future<Doubt> joinSession(
    int sessionId, {
    required String name,
    required String email,
    required String topic,
    required String question,
  }) async {
    final data = await _send(
      'POST',
      '/api/sessions/$sessionId/doubts',
      body: {
        'student_name': name,
        'student_email': email,
        'topic': topic,
        'question': question,
      },
    );
    return _parse(() => Doubt.fromJson(_expectObject(data)));
  }

  Future<List<Doubt>> getQueue(int sessionId) async {
    final data = _expectList(
      await _send('GET', '/api/sessions/$sessionId/queue', mentorOnly: true),
    );
    return data
        .map((item) => _parse(() => Doubt.fromJson(_expectObject(item))))
        .toList();
  }

  Future<Doubt> takeNext(int sessionId) async {
    final data = await _send(
      'POST',
      '/api/sessions/$sessionId/next',
      mentorOnly: true,
    );
    return _parse(() => Doubt.fromJson(_expectObject(data)));
  }

  Future<Doubt?> getCurrentDoubt(int sessionId) async {
    final data = await _send(
      'GET',
      '/api/sessions/$sessionId/current',
      mentorOnly: true,
    );
    return data == null
        ? null
        : _parse(() => Doubt.fromJson(_expectObject(data)));
  }

  Future<Map<String, int>> getStats(int sessionId) async {
    final data = _expectObject(
      await _send('GET', '/api/sessions/$sessionId/stats', mentorOnly: true),
    );
    if (data.values.any((value) => value is! int)) {
      throw const ApiException('The server returned invalid statistics.');
    }
    return data.map((status, count) => MapEntry(status, count as int));
  }

  Future<Doubt> getDoubt(int doubtId) async {
    final data = await _send('GET', '/api/doubts/$doubtId');
    return _parse(() => Doubt.fromJson(_expectObject(data)));
  }

  Future<Doubt> markSolved(int doubtId) async {
    final data = await _send(
      'PATCH',
      '/api/doubts/$doubtId/solved',
      mentorOnly: true,
    );
    return _parse(() => Doubt.fromJson(_expectObject(data)));
  }

  Future<Doubt> markSkipped(int doubtId) async {
    final data = await _send(
      'PATCH',
      '/api/doubts/$doubtId/skipped',
      mentorOnly: true,
    );
    return _parse(() => Doubt.fromJson(_expectObject(data)));
  }

  Future<dynamic> _send(
    String method,
    String path, {
    Map<String, dynamic>? body,
    bool mentorOnly = false,
  }) async {
    final request = http.Request(method, Uri.parse('$baseUrl$path'));
    if (body != null) {
      request.headers['Content-Type'] = 'application/json';
      request.body = jsonEncode(body);
    }
    if (mentorOnly && _mentorToken != null) {
      request.headers['Authorization'] = 'Bearer $_mentorToken';
    }

    final http.Response response;
    try {
      response = await (() async {
        final streamed = await _client.send(request);
        return http.Response.fromStream(streamed);
      })().timeout(requestTimeout);
    } on http.ClientException {
      throw const ApiException(
        'Could not reach the server. Check that the backend is running.',
      );
    } on TimeoutException {
      throw const ApiException(
        'The server took too long to respond. Please try again.',
      );
    }

    final decoded = _decode(response);
    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }
    if (decoded is Map<String, dynamic> && decoded['message'] is String) {
      throw ApiException(
        decoded['message'] as String,
        statusCode: response.statusCode,
      );
    }
    throw ApiException(
      'Request failed with status ${response.statusCode}',
      statusCode: response.statusCode,
    );
  }

  dynamic _decode(http.Response response) {
    if (response.bodyBytes.isEmpty) {
      return null;
    }
    try {
      return jsonDecode(utf8.decode(response.bodyBytes));
    } on FormatException {
      if (response.statusCode >= 200 && response.statusCode < 300) {
        throw const ApiException('The server returned an invalid response.');
      }
      return null;
    }
  }

  List<dynamic> _expectList(dynamic value) {
    if (value is List<dynamic>) return value;
    throw const ApiException('The server returned an invalid list response.');
  }

  Map<String, dynamic> _expectObject(dynamic value) {
    if (value is Map<String, dynamic>) return value;
    throw const ApiException('The server returned an invalid object response.');
  }

  T _parse<T>(T Function() parse) {
    try {
      return parse();
    } on TypeError {
      throw const ApiException(
        'The server returned data in an invalid format.',
      );
    }
  }
}
