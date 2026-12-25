@extends('layouts.app')
@section('title','Staff Management')
@section('subtitle','Named accounts and the approved role matrix. Passwords require at least 12 characters.')
@section('content')
<section class="panel">
    <h2>Create staff account</h2>
    @include('admin.staff-form',['u'=>null])
</section>
<section class="panel mt-5">
    <h2>Existing accounts</h2>
    @foreach($users as $u)
        <div class="border-b py-4">
            <p class="break-words">{{ $u->name }} · {{ $u->email }} · {{ $u->active?'Active':'Disabled' }} · {{ $u->getRoleNames()->join(', ') }}</p>
            <x-record-actions>
                <details id="staff-account-{{ $u->id }}" @if(old('staff_form') === (string) $u->id && $errors->any())open @endif>
                    <summary class="cursor-pointer" data-action-icon="edit" aria-label="Edit account for {{ $u->name }}">Edit account</summary>
                    @include('admin.staff-form')
                </details>
            </x-record-actions>
        </div>
    @endforeach
    <div class="mt-5">{{ $users->links() }}</div>
</section>
@endsection
