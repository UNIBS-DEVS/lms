@extends('layouts.app')

@section('title', 'Dashboard | Unibs Tools')

@push('styles')
    <style>
        html {
            scroll-behavior: smooth;
        }

        .card-body h1,
        .card-body h2,
        .card-body h3,
        .card-body h4,
        .card-body h5,
        .card-body h6 {
            color: #3480f1;
        }

        .back-to-top {
            position: fixed;
            bottom: 25px;
            right: 25px;
            z-index: 999;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3480f1, #5b9df9);
            border: none;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-size: 20px;
            box-shadow: 0 8px 20px rgba(52, 128, 241, 0.35);
            transition: all 0.3s ease;
        }

        .back-to-top:hover {
            transform: translateY(-5px) scale(1.05);
            background: linear-gradient(135deg, #2563eb, #3b82f6);
            box-shadow: 0 12px 25px rgba(37, 99, 235, 0.45);
            color: #fff;
        }

        .back-to-top:active {
            transform: scale(0.95);
        }

        .list-group-item {
            border: none;
            border-radius: 12px !important;
            margin-bottom: 10px;
            background: #f4f8ff;
            color: #3480f1;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .list-group-item:hover {
            background: linear-gradient(135deg, #3480f1, #5b9df9);
            color: #fff;
            transform: translateX(5px);
            box-shadow: 0 6px 18px rgba(52, 128, 241, 0.25);
        }

        .list-group-item:focus {
            background: linear-gradient(135deg, #3480f1, #5b9df9);
            color: #fff;
        }
    </style>
@endpush
@section('content')

    <div class="container-fluid" id="top-page">
        <div class="container-fluid">

            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="mb-0">Admin Documentation</h3>

                <a href="{{ route('batches.create') }}" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i>
                </a>
            </div>

            <div class="row">
                <div class="col-12">

                    <!-- Introduction -->
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-body">
                            <h4 class="fw-bold mb-3">Table of Contents</h4>

                            <div class="list-group">
                                <a href="#login-procedure" class="list-group-item list-group-item-action">
                                    1. Login Procedure
                                </a>

                                <a href="#user-management" class="list-group-item list-group-item-action">
                                    2. User Management
                                </a>

                                <a href="#course-management" class="list-group-item list-group-item-action">
                                    3. Course Management
                                </a>
                            </div>

                            <h5 class="mt-4">1. Purpose</h5>
                            <p>
                                This document defines the roles and responsibilities of Admin users
                                in managing the Training Management System.
                            </p>

                            <h5 class="mt-4">2. Scope</h5>
                            <p>
                                This SOP applies to Admin, Super Admin, and Training Coordinators.
                            </p>

                            <h5 class="mt-4">3. Admin Responsibilities</h5>

                            <ul class="ps-3">
                                <li>Manage users (Trainer & Learner)</li>
                                <li>Assign roles and permissions</li>
                                <li>Create and manage courses</li>
                                <li>Schedule sessions</li>
                                <li>Monitor reports and performance</li>
                            </ul>
                        </div>
                    </div>

                    <!-- Login Procedure -->
                    <div class="card shadow-sm border-0 mb-4" id="login-procedure">
                        <div class="card-body">

                            <h4 class="fw-bold mb-3">4. Login Procedure</h4>

                            <p class="mb-3">
                                Login with the given user/LMS ID and password.
                            </p>

                            <div class="border rounded p-3 bg-light mb-3">
                                <h6 class="fw-bold">Step 1:</h6>
                                <p class="mb-0">Enter Admin ID & Password</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step1.png') }}" alt="Login Step 1"
                                        class="img-fluid" style="max-width: 400px; max-height: 400px;">
                                </div>
                            </div>

                            <div class="border rounded p-3 bg-light mb-3">
                                <h6 class="fw-bold">Step 2:</h6>
                                <p class="mb-0">Click Login</p>
                            </div>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 3:</h6>
                                <p class="mb-0">Access Dashboard</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step2.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>

                        </div>
                    </div>

                    <!-- User Management -->
                    <div class="card shadow-sm border-0 mb-4" id="user-management">
                        <div class="card-body">

                            <h4 class="fw-bold mb-3">5. User Management</h4>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 1:</h6>
                                <p class="mb-0">Create Trainer/Learner</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step3.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 2:</h6>
                                <p class="mb-0">Assign Roles</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step4.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 3:</h6>
                                <p class="mb-0">Activate/Deactivate Users</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step5.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 4:</h6>
                                <p class="mb-0">Users Added Successfully</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step6.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>
                        </div>
                    </div>


                    <!-- Course Management -->
                    <div class="card shadow-sm border-0 mb-4" id="course-management">
                        <div class="card-body">

                            <h4 class="fw-bold mb-3">3. Course Management</h4>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 1:</h6>
                                <p class="mb-0">Create Course</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step7.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 2:</h6>
                                <p class="mb-0">Assign Course to Batch</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step8.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 3:</h6>
                                <p class="mb-0">Activate/Deactivate Users</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step5.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>

                            <div class="border rounded p-3 bg-light">
                                <h6 class="fw-bold">Step 4:</h6>
                                <p class="mb-0">Users Added Successfully</p>

                                <div class="text-center mt-2">
                                    <img src="{{ asset('assets/images/login-step6.png') }}" alt="Login Step 1"
                                        class="img-fluid">
                                </div>

                            </div>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>
    <a href="#top-page" class="btn btn-primary back-to-top">
        <i class="fa-solid fa-arrow-up"></i>
    </a>
@endsection
