@extends('admin.layouts.master')
@section('content')

@php
    $tab = ['title' => translate('Firebase Settings')];
@endphp

@include('admin.setting.partials.firebase')

@endsection