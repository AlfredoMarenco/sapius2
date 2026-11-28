<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Clase en Vivo Zoom - Sapius' }}</title>
    <style>
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            background: #0b1324;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #ffffff;
        }
        #zmmtg-root {
            width: 100% !important;
            height: 100% !important;
            position: relative !important;
            display: block !important;
        }
        .sapius-overlay {
            position: fixed;
            inset: 0;
            z-index: 99999;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: radial-gradient(circle at top, #152544 0%, #0b1324 100%);
            padding: 24px;
            text-align: center;
        }
        .sapius-card {
            max-width: 460px;
            width: 100%;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 16px;
            padding: 28px 24px;
            backdrop-filter: blur(10px);
        }
        .spinner {
            width: 42px;
            height: 42px;
            border: 3px solid rgba(255, 255, 255, 0.2);
            border-top-color: #3b82f6;
            border-radius: 50%;
            margin: 0 auto 16px;
            animation: spin 0.9s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 16px;
            padding: 10px 20px;
            border-radius: 10px;
            border: 0;
            background: #2563eb;
            color: #fff;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
        }
        .btn:hover {
            background: #1d4ed8;
        }
        .err-box {
            margin-top: 12px;
            padding: 10px 12px;
            border-radius: 8px;
            background: rgba(239, 68, 68, 0.16);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fecaca;
            font-size: 12px;
            text-align: left;
            word-break: break-word;
            white-space: pre-wrap;
        }
    </style>
</head>
<body>
@if (request()->boolean('left'))
    <div class="sapius-overlay">
        <div class="sapius-card">
            <h2 style="margin: 0 0 8px; font-size: 20px;">Saliste de la clase en vivo</h2>
            <p style="margin: 0; font-size: 13px; color: #cbd5e1;">
                Sigues dentro de la plataforma Sapius. Si la sesión continúa activa, puedes volver a ingresar cuando quieras.
            </p>
            <a href="{{ $embedUrl }}" class="btn">Volver a entrar a la clase</a>
        </div>
    </div>
@else
    <div id="loading-overlay" class="sapius-overlay">
        <div class="sapius-card">
            <div class="spinner" id="spinner"></div>
            <h2 id="status-title" style="margin: 0 0 8px; font-size: 18px;">Conectando con la clase en vivo...</h2>
            <p id="status-desc" style="margin: 0; font-size: 13px; color: #cbd5e1;">
                Validando tu acceso en Sapius e inicializando la sala de Zoom.
            </p>
            <div id="err-box" class="err-box" style="display: none;"></div>
            <button id="retry-btn" type="button" class="btn" style="display: none;" onclick="window.location.reload()">
                Reintentar conexión
            </button>
        </div>
    </div>

    <div id="zmmtg-root"></div>
    <div id="aria-notify-area"></div>

    <script src="https://source.zoom.us/6.10.5/lib/vendor/react.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/react-dom.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/redux.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/redux-thunk.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/react-redux.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/lodash.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/zoom-meeting-6.10.5.min.js"></script>

    <script>
        (function () {
            var signatureUrl = @json($signatureUrl);
            var leaveUrl = @json($embedUrl . '?left=1');
            var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            function showError(title, detail) {
                document.getElementById('spinner').style.display = 'none';
                document.getElementById('status-title').textContent = title;
                document.getElementById('status-desc').textContent = 'Verifica que la app General (Meeting SDK) tenga activado el switch Embed -> Meeting SDK en Zoom Marketplace.';
                var box = document.getElementById('err-box');
                box.style.display = 'block';
                box.textContent = typeof detail === 'string' ? detail : JSON.stringify(detail, null, 2);
                document.getElementById('retry-btn').style.display = 'inline-flex';
            }

            if (typeof ZoomMtg === 'undefined') {
                showError('No se cargó el SDK de Zoom', 'Verifica la conexión con https://source.zoom.us/6.10.5');
                return;
            }

            try {
                ZoomMtg.setZoomJSLib('https://source.zoom.us/6.10.5/lib', '/av');
                ZoomMtg.preLoadWasm();
                ZoomMtg.prepareWebSDK();
                if (ZoomMtg.i18n) {
                    ZoomMtg.i18n.load('es-ES');
                    ZoomMtg.i18n.reload('es-ES');
                }
            } catch (e) {
                showError('Error al preparar Zoom Web SDK', e && e.message ? e.message : String(e));
                return;
            }

            fetch(signatureUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                credentials: 'same-origin'
            })
            .then(function (res) {
                return res.json().then(function (data) {
                    if (!res.ok) {
                        throw new Error(data.message || ('Error HTTP ' + res.status));
                    }
                    return data;
                });
            })
            .then(function (data) {
                ZoomMtg.init({
                    leaveUrl: leaveUrl,
                    patchJsMedia: true,
                    leaveOnPageUnload: true,
                    isSupportAV: true,
                    disableInvite: true,
                    disableCallOut: true,
                    success: function () {
                        ZoomMtg.join({
                            sdkKey: data.sdkKey,
                            signature: data.signature,
                            meetingNumber: data.meetingNumber,
                            passWord: data.password || '',
                            userName: data.userName,
                            userEmail: data.userEmail || '',
                            success: function () {
                                var overlay = document.getElementById('loading-overlay');
                                if (overlay) overlay.style.display = 'none';
                            },
                            error: function (err) {
                                showError('No se pudo unir a la reunión en Zoom', err);
                            }
                        });
                    },
                    error: function (err) {
                        showError('No se pudo inicializar la sala de Zoom', err);
                    }
                });
            })
            .catch(function (err) {
                showError('Error al obtener firma de acceso', err && err.message ? err.message : String(err));
            });
        })();
    </script>
@endif
</body>
</html>
