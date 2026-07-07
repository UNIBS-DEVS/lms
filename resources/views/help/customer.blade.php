@extends('layouts.app')

@section('title', 'Dashboard | Unibs Tools')

@section('content')

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 class="mb-0">Customer Documentation</h3>

            <a href="{{ route('batches.create') }}" class="btn btn-primary">
                <i class="fa-solid fa-plus"></i>
            </a>
        </div>

        <div class="row justify-content-center">
            <div class="col-xl-12 col-lg-12">

                <div class="card shadow-sm border-0">
                    <div class="card-body"> 
                        <p>This is the customer documentation for the application.</p>
                    </div>
                </div>

            </div>
        </div>

    </div>
@endsection
