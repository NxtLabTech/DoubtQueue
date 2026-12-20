import 'package:flutter/material.dart';

import '../services/api_service.dart';
import '../theme/app_theme.dart';
import '../utils/validators.dart';
import '../widgets/button_spinner.dart';
import 'state_views.dart';

class CreateSessionCard extends StatefulWidget {
  const CreateSessionCard({super.key, required this.onCreate});

  final Future<void> Function(String title, String mentorName) onCreate;

  @override
  State<CreateSessionCard> createState() => _CreateSessionCardState();
}

class _CreateSessionCardState extends State<CreateSessionCard> {
  final _formKey = GlobalKey<FormState>();
  final _title = TextEditingController();
  final _mentorName = TextEditingController();
  final _titleFocus = FocusNode();
  final _mentorFocus = FocusNode();
  bool _creating = false;
  String? _error;
  String? _success;

  @override
  void dispose() {
    _title.dispose();
    _mentorName.dispose();
    _titleFocus.dispose();
    _mentorFocus.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_creating) return;
    if (!_formKey.currentState!.validate()) {
      if (_title.text.trim().isEmpty) {
        _titleFocus.requestFocus();
      } else {
        _mentorFocus.requestFocus();
      }
      return;
    }

    setState(() {
      _creating = true;
      _error = null;
      _success = null;
    });

    try {
      await widget.onCreate(_title.text.trim(), _mentorName.text.trim());
      if (!mounted) return;
      _formKey.currentState!.reset();
      setState(() => _success = 'Session created. It is selected below.');
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    }
    if (!mounted) return;
    setState(() => _creating = false);
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextFormField(
                controller: _title,
                focusNode: _titleFocus,
                decoration: const InputDecoration(
                  labelText: 'Session title',
                  hintText: 'For example: PHP Basics Doubt Session',
                  prefixIcon: Icon(Icons.title),
                ),
                textInputAction: TextInputAction.next,
                maxLength: 255,
                onChanged: (_) {
                  if (_success != null) setState(() => _success = null);
                },
                onFieldSubmitted: (_) => _mentorFocus.requestFocus(),
                validator: (value) => _required(value, 'Enter a session title'),
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _mentorName,
                focusNode: _mentorFocus,
                decoration: const InputDecoration(
                  labelText: 'Mentor name',
                  hintText: 'For example: Priya',
                  prefixIcon: Icon(Icons.person_outline),
                ),
                validator: (value) => _required(value, 'Enter your name'),
                textInputAction: TextInputAction.done,
                maxLength: 255,
                onChanged: (_) {
                  if (_success != null) setState(() => _success = null);
                },
                onFieldSubmitted: (_) => _submit(),
              ),
              if (_error != null) ...[
                const SizedBox(height: itemGap),
                ErrorBanner(message: _error!),
              ],
              if (_success != null) ...[
                const SizedBox(height: itemGap),
                SuccessBanner(message: _success!),
              ],
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: FilledButton.icon(
                  onPressed: _creating ? null : _submit,
                  icon: _creating
                      ? const ButtonSpinner()
                      : const Icon(Icons.add),
                  label: Text(_creating ? 'Creating...' : 'Start session'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  String? _required(String? value, String message) {
    return requiredText(value, message);
  }
}
