@extends('emails.layout')

@section('title', $mailSubject)

@section('content')
<h1 style="margin: 0 0 16px; font-size: 20px; font-weight: 700; color: #0f172a; line-height: 1.3;">
    {{ $mailSubject }}
</h1>
<div style="font-size: 15px; line-height: 1.6; color: #334155; white-space: pre-wrap;">{{ $mailMessage }}</div>
@endsection
