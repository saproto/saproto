@php
    use Sentry\Laravel\Integration;
@endphp

<!DOCTYPE html>
<html lang="en" class="position-relative mh-100">
    <head>
        <meta charset="utf-8" />
        <meta http-equiv="X-UA-Compatible" content="IE=edge" />
        <meta
            name="viewport"
            content="initial-scale=1, maximum-scale=1, user-scalable=no"
        />
        <meta name="csrf-token" content="{{ csrf_token() }}" />

        {!! Integration::sentryMeta() !!}

        <meta name="theme-color" content="#C1FF00" />

        @foreach (Config::array('proto.domains.static') as $domain)
            <link rel="preconnect" href="{{ $domain }}" />
        @endforeach

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />

        <link
            rel="shortcut icon"
            href="{{ asset('images/favicons/favicon' . mt_rand(1, 4) . '.png') }}"
        />
        <link
            rel="search"
            type="application/opensearchdescription+xml"
            title="S.A. Proto"
            href="{{ route('search::opensearch') }}"
        />

        <title>
            @if (! App::environment('production'))
                [{{ strtoupper(config('app.env')) }}]
            @endif
            S.A. Proto |
            @yield('page-title', 'Default Page Title')
        </title>

        @stack('head')

        @include('website.assets.stylesheets')

        @stack('stylesheet')

        @section('opengraph')
            <meta property="og:url" content="{{ Request::url() }}" />
            <meta property="og:type" content="website" />
            <meta
                property="og:title"
                content="@yield('page-title', 'Website')"
            />
            <meta
                property="og:description"
                content="@yield('og-description', 'S.A. Proto is the study association for Creative Technology at the University of Twente.')"
            />
            <meta
                property="og:image"
                content="@yield('og-image', asset('images/logo/og-image.webp'))"
            />
        @endsection()

        @yield('opengraph')

        @if (Config::string('proto.analytics_url') != '')
            <!-- OpenPanel -->
            <script @cspNonce>
                window.op =
                    window.op ||
                    (function () {
                        var n = []
                        return new Proxy(
                            function () {
                                arguments.length &&
                                    n.push([].slice.call(arguments))
                            },
                            {
                                get: function (t, r) {
                                    return 'q' === r
                                        ? n
                                        : function () {
                                              n.push(
                                                  [r].concat(
                                                      [].slice.call(arguments)
                                                  )
                                              )
                                          }
                                },
                                has: function (t, r) {
                                    return 'q' === r
                                },
                            }
                        )
                    })()
                window.op('init', {
                    apiUrl: '{{ Config::string('proto.analytics_url') }}',
                    clientId:
                        '{{ Config::string('proto.analytics_client_id') }}',
                    trackScreenViews: true,
                    trackOutgoingLinks: true,
                    trackAttributes: true,
                })
            </script>
            <script src="https://openpanel.dev/op1.js" defer async></script>
            <!-- End OpenPanel -->
        @endif
    </head>

    <body>
        @yield('body')

        @if (! App::isDownForMaintenance())
            @include('components.modals.flashmessages')

            <div
                class="position-absolute start-50 top-0"
                style="margin-top: 70px"
                id="alert-wrapper"
            ></div>

            @if (Auth::check())
                @include('components.modals.achievement-popup')
            @endif

            @include('components.modals.errormessages')

            <!-- Modals -->
            @stack('modals')

            <!-- Global scripts -->
            @include('website.assets.javascripts')

            <!-- Page scripts -->
            @stack('javascript')
        @endif
    </body>
</html>
