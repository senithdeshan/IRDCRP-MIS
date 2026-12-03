<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @stack('head')
    </head>
    <body class="font-sans antialiased bg-[#f6f7fb] text-slate-800 {{ request()->routeIs('productive-partnership.*', 'farmer-organizations.*', 'selected-eois.*', 'reviewed-interviews.*', 'field-visits.*', 'approved-farmer-producer-groups.*', 'full-proposals.*', 'agreement-sign-fop.*', 'youth-women.*', 'business-information.*', 'individual-eois.*', 'individual-workflow.*', 'individual-agreement.*') ? 'component-workspace' : '' }}">
        <div class="min-h-screen lg:pl-72">
            @include('layouts.navigation')

            @auth
                <div class="app-topbar">
                    <div class="app-topbar-inner">
                        <div class="app-topbar-welcome">
                            <span class="app-topbar-menu" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
                                </svg>
                            </span>
                            <p>Welcome back, <span>{{ $layoutUserName }}</span></p>
                        </div>

                        <div class="app-topbar-profile">
                            <a href="{{ route('profile.edit') }}" class="app-topbar-avatar" aria-label="{{ 'Open profile for '.$layoutUserName }}">
                                @if ($layoutUserPhotoUrl)
                                    <img src="{{ $layoutUserPhotoUrl }}" alt="{{ 'Photo of '.$layoutUserName }}" class="app-topbar-photo">
                                @elseif ($layoutUser->isProtectedSuperAdmin())
                                    <img src="{{ asset('images/logos/super-admin-badge.svg') }}" alt="Super Admin" class="app-topbar-badge">
                                @else
                                    {{ $layoutUserInitials }}
                                @endif
                            </a>
                            <a href="{{ route('profile.edit') }}" class="app-topbar-user" aria-label="{{ $layoutUserName.', '.$layoutStaffType.'. Open profile' }}">
                                <span title="{{ $layoutUserName }}">{{ $layoutUserName }}</span>
                                <small title="{{ $layoutStaffType }}">{{ $layoutStaffType }}</small>
                            </a>
                        </div>
                    </div>
                </div>
            @endauth

            @isset($header)
                <header class="border-b border-slate-200 bg-white/90 backdrop-blur">
                    <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main class="pb-10">
                {{ $slot }}
            </main>
        </div>

        <div class="confirm-dialog" data-confirm-dialog>
            <div class="confirm-dialog-backdrop" data-confirm-cancel></div>
            <div class="confirm-dialog-panel" role="dialog" aria-modal="true" aria-labelledby="confirm-dialog-title">
                <div class="confirm-dialog-mark" data-confirm-mark>!</div>
                <h2 id="confirm-dialog-title" class="confirm-dialog-title" data-confirm-title-text>Confirm action</h2>
                <p class="confirm-dialog-message" data-confirm-message-text>Are you sure you want to continue?</p>
                <div class="confirm-dialog-actions">
                    <button type="button" class="confirm-dialog-cancel" data-confirm-cancel data-confirm-cancel-button>Cancel</button>
                    <button type="button" class="confirm-dialog-submit" data-confirm-submit>Confirm</button>
                </div>
            </div>
        </div>

        @if (session('permission_denied'))
            @php($permissionAlert = session('permission_denied'))
            <dialog class="permission-alert" role="alertdialog" aria-labelledby="permission-denied-title" aria-describedby="permission-denied-message">
                <button type="button" class="permission-alert-close" aria-label="Close" data-close-permission-alert>×</button>
                <div class="permission-alert-content">
                    <span class="permission-alert-icon" aria-hidden="true">!</span>
                    <span class="permission-alert-badge">Permission required</span>
                    <h2 id="permission-denied-title" class="permission-alert-title">{{ $permissionAlert['title'] }}</h2>
                    <p id="permission-denied-message" class="permission-alert-description">{{ $permissionAlert['message'] }}</p>
                </div>
                <div class="permission-alert-actions">
                    <button type="button" class="permission-alert-confirm" data-close-permission-alert>Got it</button>
                </div>
            </dialog>
            <script>
                (() => {
                    const dialog = document.querySelector('.permission-alert');
                    const close = () => { if (dialog?.open) dialog.close(); document.body.classList.remove('permission-alert-open'); };
                    if (dialog && !dialog.open) dialog.showModal();
                    if (dialog?.open) document.body.classList.add('permission-alert-open');
                    dialog?.addEventListener('close', () => document.body.classList.remove('permission-alert-open'));
                    dialog?.querySelectorAll('[data-close-permission-alert]').forEach((button) => button.addEventListener('click', close));
                    dialog?.addEventListener('click', (event) => { if (event.target === dialog) close(); });
                    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(); });
                })();
            </script>
        @endif

        <script>
            (() => {
                const dialog = document.querySelector('[data-confirm-dialog]');
                const title = dialog.querySelector('[data-confirm-title-text]');
                const message = dialog.querySelector('[data-confirm-message-text]');
                const submitButton = dialog.querySelector('[data-confirm-submit]');
                const cancelButton = dialog.querySelector('[data-confirm-cancel-button]');
                const mark = dialog.querySelector('[data-confirm-mark]');
                let pendingForm = null;

                const closeDialog = () => {
                    dialog.classList.remove('is-open');
                    document.body.classList.remove('overflow-hidden');
                    pendingForm = null;
                };

                const openDialog = (form) => {
                    pendingForm = form;
                    title.textContent = form.dataset.confirmTitle || 'Confirm action';
                    message.textContent = form.dataset.confirmMessage || 'Are you sure you want to continue?';
                    submitButton.textContent = form.dataset.confirmAction || 'Confirm';
                    cancelButton.textContent = form.dataset.confirmCancel || 'Cancel';
                    submitButton.dataset.tone = form.dataset.confirmTone || 'slate';
                    mark.dataset.tone = form.dataset.confirmTone || 'slate';
                    dialog.classList.add('is-open');
                    document.body.classList.add('overflow-hidden');
                };

                document.addEventListener('submit', (event) => {
                    const form = event.target;

                    if (!(form instanceof HTMLFormElement) || ! form.matches('form[data-confirm-title]')) {
                        return;
                    }

                    event.preventDefault();
                    openDialog(form);
                });

                submitButton.addEventListener('click', () => {
                    if (! pendingForm) {
                        closeDialog();
                        return;
                    }

                    const form = pendingForm;
                    closeDialog();
                    HTMLFormElement.prototype.submit.call(form);
                });

                dialog.querySelectorAll('[data-confirm-cancel]').forEach((button) => {
                    button.addEventListener('click', closeDialog);
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && dialog.classList.contains('is-open')) {
                        closeDialog();
                    }
                });
            })();
        </script>
        <script>
            (() => {
                const key = 'irdcrp-eoi-scroll-position';
                const returnKey = 'irdcrp-eoi-return-scroll-position';
                document.addEventListener('submit', (event) => {
                    if (event.target instanceof HTMLFormElement && event.target.matches('[data-preserve-scroll]')) {
                        sessionStorage.setItem(key, JSON.stringify({ path: location.pathname + location.search, y: window.scrollY }));
                    }
                }, true);
                document.addEventListener('click', (event) => {
                    const link = event.target instanceof Element ? event.target.closest('[data-preserve-scroll-link]') : null;
                    if (link) sessionStorage.setItem(returnKey, JSON.stringify({ path: location.pathname + location.search, y: window.scrollY }));
                });
                window.addEventListener('pageshow', () => {
                    const returned = sessionStorage.getItem(returnKey);
                    if (returned) {
                        try { const position = JSON.parse(returned); if (position.path === location.pathname + location.search) { sessionStorage.removeItem(returnKey); requestAnimationFrame(() => window.scrollTo(0, position.y)); } } catch (_) { sessionStorage.removeItem(returnKey); }
                    }
                    const saved = sessionStorage.getItem(key);
                    if (!saved) return;
                    sessionStorage.removeItem(key);
                    try {
                        const position = JSON.parse(saved);
                        if (position.path === location.pathname + location.search) requestAnimationFrame(() => window.scrollTo(0, position.y));
                    } catch (_) {}
                });
            })();
        </script>
        @stack('scripts')
        @include('layouts.partials.alpine-fallback')
    </body>
</html>
