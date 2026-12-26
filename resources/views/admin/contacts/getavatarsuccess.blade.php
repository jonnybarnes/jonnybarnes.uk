@extends('master')

@section('title')
New Contact Avatar « Admin CP
@stop

@section('content')
    <p>Successfully saved the avatar contact</p>
    <img src="{{ $image }}">
@stop
