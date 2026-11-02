<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'GrowthBoost AI Onboarding')</title>
    <link rel="stylesheet" href="{{ asset('assets/global/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/global/css/bootstrap-icons.min.css') }}">

    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #7f56d9 0%, #553c9a 100%);
            --secondary: #ffbf00;
            --success: #10b981;
            --background: #f8fafc;
            --card-bg: #ffffff;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #e0f2fe 0%, #ffffff 100%);
            min-height: 100vh;
            margin: 0;
            overflow-x: hidden;
        }

        .onboarding-container {
            max-width: 480px;
            margin: 0 auto;
            padding: 20px;
            min-height: 100vh;
        }

        .progress-bar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: #e5e7eb;
            border-radius: 3px;
            overflow: hidden;
            z-index: 100;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #7f56d9, #ffbf00);
            border-radius: 3px;
            transition: width 0.5s ease;
            width: var(--progress-percent, 0%);
        }

        .screen-card {
            background: var(--card-bg);
            border-radius: 24px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            margin-top: 60px;
            padding: 40px;
            transition: transform 0.3s ease;
        }

        .screen-card:hover {
            transform: translateY(-2px);
        }

        .avatar-container {
            position: relative;
            width: 100px;
            height: 100px;
            margin: 0 auto 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #7f56d9, #553c9a);
            display: flex;
            align-items: center;
            justify-content: center;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(126, 86, 214, 0.4); }
            50% { transform: scale(1.05); box-shadow: 0 0 0 20px rgba(126, 86, 214, 0); }
            100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(126, 86, 214, 0); }
        }

        .avatar-icon {
            font-size: 48px;
            color: white;
        }

        .screen-title {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 12px;
            text-align: center;
            line-height: 1.3;
        }

        .screen-subtitle {
            font-size: 16px;
            color: #64748b;
            text-align: center;
            margin-bottom: 32px;
            line-height: 1.5;
        }

        .btn-ai {
            background: linear-gradient(135deg, #7f56d9 0%, #553c9a 100%);
            border: none;
            color: white;
            font-size: 16px;
            font-weight: 600;
            padding: 16px 32px;
            border-radius: 12px;
            width: 100%;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-ai:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(126, 86, 214, 0.3);
        }

        .btn-ai:active {
            transform: translateY(0);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid #e5e7eb;
            color: #475569;
            font-size: 14px;
            font-weight: 500;
            padding: 12px 20px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .btn-outline:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }

        .card-grid {
            display: grid;
            gap: 16px;
            margin-bottom: 24px;
        }

        .card-option {
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 16px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            min-height: 100px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .card-option:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            border-color: #cbd5e1;
        }

        .card-option.selected {
            background: linear-gradient(135deg, #7f56d9 0%, #553c9a 100%);
            color: white;
            border-color: #7f56d9;
        }

        .card-option i {
            font-size: 24px;
            opacity: 0.7;
        }

        .card-option.selected i {
            opacity: 1;
        }

        .card-option span {
            font-size: 14px;
            font-weight: 500;
        }

        .input-group {
            position: relative;
            margin-bottom: 20px;
        }

        .form-control-enhanced {
            width: 100%;
            padding: 16px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 16px;
            transition: border-color 0.3s ease;
        }

        .form-control-enhanced:focus {
            outline: none;
            border-color: #7f56d9;
            box-shadow: 0 0 0 4px rgba(126, 86, 214, 0.2);
        }

        .checkbox-option {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s ease;
            background: #ffffff;
        }

        .checkbox-option:hover {
            border-color: #cbd5e1;
        }

        .checkbox-option.selected {
            background: linear-gradient(135deg, #7f56d9 0%, #553c9a 100%);
            color: white;
            border-color: #7f56d9;
        }

        .checkbox-option input {
            cursor: pointer;
        }

        .dropdown-menu {
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            margin-top: 8px;
            background: white;
        }

        .dropdown-item {
            padding: 12px 16px;
            font-size: 14px;
            transition: background-color 0.2s ease;
        }

        .dropdown-item:hover {
            background: #f8fafc;
        }

        .ai-team-member {
            background: #f8fafc;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 16px;
            border-left: 4px solid #7f56d9;
        }

        .ai-team-title {
            font-size: 18px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .ai-team-role {
            font-size: 12px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }

        .ai-team-desc {
            font-size: 14px;
            color: #64748b;
            line-height: 1.4;
        }

        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }

        .spinner {
            width: 50px;
            height: 50px;
            border: 4px solid #e5e7eb;
            border-top-color: #7f56d9;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .skip-link {
            position: absolute;
            top: 16px;
            right: 16px;
            color: #64748b;
            font-size: 14px;
            text-decoration: none;
        }

        .skip-link:hover {
            color: #7f56d9;
        }
    </style>
</head>
<body>
    @csrf
    <div class="progress-bar">
        <div class="progress-fill" id="progressFill" style="--progress-percent: 0%"></div>
    </div>

    <div class="onboarding-container" id="onboardingContainer">
        @yield('content')
    </div>

    <div class="loading-overlay" id="loadingOverlay" style="display: none;">
        <div class="spinner"></div>
    </div>

    <script src="{{ asset('assets/global/js/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('assets/global/js/bootstrap.bundle.min.js') }}"></script>

    <script>
        'use strict';

        $(document).ready(function() {
            const progressPercent = {{ $progressPercent ?? 0 }};
            document.getElementById('progressFill').style.setProperty('--progress-percent', progressPercent + '%');
        });

        function showLoading() {
            $('#loadingOverlay').show();
        }

        function hideLoading() {
            $('#loadingOverlay').hide();
        }

        function updateProgress(percent) {
            $('#progressFill').css('--progress-percent', percent + '%');
        }

        function nextStep(url) {
            showLoading();
            setTimeout(() => {
                window.location.href = url;
            }, 500);
        }
    </script>
</body>
</html>