@extends('layouts.app')

@section('title', 'Batch Courses | Unibs Tools')

@section('content')

    @include('partials.message')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="mb-0">Batch Courses</h3>

        {{-- Optional Add Button (if needed) --}}
        {{-- 
        <a href="{{ route('batch-courses.create') }}" class="btn btn-primary">
            <i class="fa-solid fa-plus"></i>
        </a> 
        --}}
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle bg-white w-100" id="listTable">

            <thead>
                <tr>
                    <th>Batch Name</th>
                    <th>Customer</th>
                    <th>Courses</th>
                    <th width="120">Status</th>
                    <th width="150">Actions</th>
                </tr>

                <tr class="filter-row">
                    @foreach (['Batch name', 'Customer', 'Courses', 'Status'] as $label)
                        <th>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control column-search" placeholder="{{ $label }}">
                                <span class="input-group-text clear-input">
                                    <i class="fa fa-times"></i>
                                </span>
                            </div>
                        </th>
                    @endforeach
                    <th></th>
                </tr>
            </thead>

            <tbody>
                @foreach ($batches as $batch)
                    <tr>
                        <td>{{ $batch->name }}</td>

                        <td>{{ $batch->customer?->name ?? '-' }}</td>

                        {{-- Courses Count Badge like Topics --}}
                        <td class="text-center">
                            @php
                                $count = $batch->courses_count ?? 0;
                                $badgeClass = $count === 0 ? 'bg-danger' : 'bg-success';
                            @endphp

                            <span class="badge {{ $badgeClass }} py-2 px-3">
                                {{ $count }}
                            </span>
                        </td>

                        {{-- Status like Course --}}
                        <td>
                            @if ($batch->status === 'inactive')
                                <span class="badge bg-danger-subtle text-danger">
                                    <i class="fa fa-circle-xmark me-1"></i> Inactive
                                </span>
                            @else
                                <span class="badge bg-success-subtle text-success">
                                    <i class="fa fa-circle-check me-1"></i> Active
                                </span>
                            @endif
                        </td>

                        {{-- Actions like Course --}}
                        <td class="text-center">

                            <a href="{{ route('batch-courses.show', $batch->id) }}" class="btn btn-outline-info btn-sm">
                                <i class="fa fa-eye"></i>
                            </a>

                            @if (auth()->user()->role === 'admin')
                                <a href="{{ route('batch-courses.edit', $batch->id) }}"
                                    class="btn btn-outline-warning btn-sm">
                                    <i class="fa-solid fa-pen"></i>
                                </a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>

        </table>
    </div>

@endsection
