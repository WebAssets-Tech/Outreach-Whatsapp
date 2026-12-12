@extends($activeTemplate . 'layouts.master')
@section('content')
    @php
        $endpoint = url('api/wa-web/v1/send-message');
        $curlSnippet = "curl -X POST \"{$endpoint}\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\n    \"app_key\": \"{$app->app_key}\",\n    \"auth_key\": \"{$app->auth_key}\",\n    \"to\": \"919876543210\",\n    \"message\": \"Hello from OutReach API!\"\n  }'";
        $phpSnippet = "\$response = Http::post('{$endpoint}', [\n    'app_key'  => '{$app->app_key}',\n    'auth_key' => '{$app->auth_key}',\n    'to'       => '919876543210',\n    'message'  => 'Hello from OutReach API!',\n]);";
        $jsSnippet = "await fetch('{$endpoint}', {\n  method: 'POST',\n  headers: { 'Content-Type': 'application/json' },\n  body: JSON.stringify({\n    app_key: '{$app->app_key}',\n    auth_key: '{$app->auth_key}',\n    to: '919876543210',\n    message: 'Hello from OutReach API!'\n  })\n});";
    @endphp
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Endpoint:') <code>POST {{ $endpoint }}</code></p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.apps.logs', $app->id) }}" class="btn btn--info btn-sm">@lang('View Logs')</a>
                    <a href="{{ route('user.wa_web.apps.index') }}" class="btn btn--dark btn-sm"><i class="las la-arrow-left"></i> @lang('Back')</a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="row gy-4">
                <div class="col-md-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('App Key')</span>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <code id="appKeyVal">{{ $app->app_key }}</code>
                            <button type="button" class="btn btn-sm btn--outline-base copyCodeBtn" data-target="appKeyVal"><i class="las la-copy"></i></button>
                        </div>
                    </div></div>
                </div>
                <div class="col-md-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('Auth Key')</span>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <code id="authKeyVal">{{ $app->auth_key }}</code>
                            <button type="button" class="btn btn-sm btn--outline-base copyCodeBtn" data-target="authKeyVal"><i class="las la-copy"></i></button>
                        </div>
                    </div></div>
                </div>

                @foreach (['cURL' => ['id' => 'codeCurl', 'src' => $curlSnippet], 'PHP (Laravel HTTP)' => ['id' => 'codePhp', 'src' => $phpSnippet], 'JavaScript (fetch)' => ['id' => 'codeJs', 'src' => $jsSnippet]] as $label => $item)
                    <div class="col-12">
                        <div class="card custom--card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h6 class="mb-0">{{ $label }}</h6>
                                <button type="button" class="btn btn-sm btn--outline-base copyCodeBtn" data-target="{{ $item['id'] }}"><i class="las la-copy"></i> @lang('Copy')</button>
                            </div>
                            <div class="card-body">
                                <pre class="mb-0 p-2 rounded bg-dark text-light" id="{{ $item['id'] }}"><code>{{ $item['src'] }}</code></pre>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        document.querySelectorAll('.copyCodeBtn').forEach(btn => {
            btn.addEventListener('click', () => {
                const txt = document.getElementById(btn.dataset.target)?.innerText || '';
                navigator.clipboard?.writeText(txt);
                notify('success', 'Copied to clipboard.');
            });
        });
    </script>
@endpush
