Topic: {!! \App\Mail\ContactMessage::TOPICS[$data['subject']] !!}
Name: {!! $data['name'] !!}
Email: {!! $data['email'] !!}
Phone: {!! $data['phone'] ?? '' ?: 'not given' !!}
Company: {!! $data['company'] ?? '' ?: 'not given' !!}

{!! $data['message'] !!}
