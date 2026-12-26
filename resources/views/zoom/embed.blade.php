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
            display: none;
            position: fixed !important;
            inset: 0 !important;
            width: 100% !important;
            height: 100% !important;
            background-color: #0b1324 !important;
        }
        .meeting-client,
        .meeting-client-inner {
            width: 100% !important;
            height: 100% !important;
        }
        .sapius-status-bar {
            position: fixed;
            top: 10px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 99999;
            background: rgba(15, 23, 42, 0.92);
            border: 1px solid rgba(59, 130, 246, 0.45);
            color: #e2e8f0;
            padding: 8px 16px;
            border-radius: 9999px;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        }
        .sapius-overlay {
            position: fixed;
            inset: 0;
            z-index: 999999;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: radial-gradient(circle at top, #152544 0%, #0b1324 100%);
            padding: 24px;
            text-align: center;
        }
        .sapius-card {
            max-width: 480px;
            width: 100%;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 16px;
            padding: 28px 24px;
            backdrop-filter: blur(10px);
        }
        .spinner-sm {
            width: 14px;
            height: 14px;
            border: 2px solid rgba(255, 255, 255, 0.25);
            border-top-color: #60a5fa;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        .btn-sapius {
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
        .btn-sapius:hover {
            background: #1d4ed8;
            color: #fff;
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
            <a href="{{ $embedUrl }}" class="btn-sapius">Volver a entrar a la clase</a>
        </div>
    </div>
@else
    <div id="status-bar" class="sapius-status-bar">
        <div class="spinner-sm"></div>
        <span id="status-text">1/3 Validando acceso en Sapius...</span>
    </div>

    <div id="error-overlay" class="sapius-overlay" style="display: none;">
        <div class="sapius-card">
            <h2 id="error-title" style="margin: 0 0 8px; font-size: 18px;">No se pudo conectar la sala de Zoom</h2>
            <p id="error-desc" style="margin: 0; font-size: 13px; color: #cbd5e1;">
                Revisa el detalle técnico del SDK abajo.
            </p>
            <div id="err-box" class="err-box"></div>
            <button type="button" class="btn-sapius" onclick="window.location.reload()">
                Reintentar conexión
            </button>
        </div>
    </div>

    <script src="https://source.zoom.us/6.10.5/lib/vendor/react.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/react-dom.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/redux.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/redux-thunk.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/lib/vendor/lodash.min.js"></script>
    <script src="https://source.zoom.us/6.10.5/zoom-meeting-6.10.5.min.js"></script>

    <script>
        (function () {
            var signatureUrl = @json($signatureUrl);
            var leaveUrl = @json($leaveUrl ?? ($embedUrl . '?left=1'));
            var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            var statusBar = document.getElementById('status-bar');
            var statusText = document.getElementById('status-text');

            function setStatus(msg) {
                if (statusText) statusText.textContent = msg;
            }

            function hideStatus() {
                if (statusBar) statusBar.style.display = 'none';
            }

            function showError(title, detail) {
                hideStatus();
                var rootEl = document.getElementById('zmmtg-root');
                if (rootEl) rootEl.style.display = 'none';
                document.getElementById('error-title').textContent = title;
                document.getElementById('err-box').textContent =
                    typeof detail === 'string' ? detail : JSON.stringify(detail, null, 2);
                document.getElementById('error-overlay').style.display = 'flex';
            }

            window.addEventListener('error', function (e) {
                if (e && e.message && e.message.indexOf('ResizeObserver') === -1) {
                    console.error('Zoom embed error:', e.message);
                }
            });

            if (typeof ZoomMtg === 'undefined') {
                showError('No se pudo cargar Zoom Meeting SDK', 'El navegador no pudo descargar zoom-meeting-6.10.5.min.js desde source.zoom.us.');
                return;
            }

            ZoomMtg.preLoadWasm();
            ZoomMtg.prepareWebSDK();
            ZoomMtg.i18n.load('es-ES');
            ZoomMtg.i18n.reload('es-ES');

            fetch(signatureUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                credentials: 'same-origin'
            })
            .then(async function (res) {
                var contentType = res.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    if (res.status === 419) {
                        throw new Error('Tu sesión ha expirado. Recarga la página e inicia sesión de nuevo.');
                    }
                    throw new Error('Respuesta inesperada del servidor (HTTP ' + res.status + '). Intenta recargar la página.');
                }
                var data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || ('Error HTTP ' + res.status));
                }
                return data;
            })
            .then(function (data) {
                setStatus('2/3 Inicializando reproductor Zoom...');
                var rootEl = document.getElementById('zmmtg-root');
                if (rootEl) {
                    rootEl.style.display = 'block';
                }

                ZoomMtg.init({
                    leaveUrl: leaveUrl,
                    patchJsMedia: true,
                    isSupportAV: true,
                    isSupportChat: true,
                    isSupportQA: true,
                    screenShare: true,
                    disableInvite: true,
                    success: function () {
                        setStatus('3/3 Entrando a la clase como ' + data.userName + '...');
                        ZoomMtg.join({
                            sdkKey: data.sdkKey,
                            signature: data.signature,
                            meetingNumber: String(data.meetingNumber),
                            passWord: data.password || '',
                            userName: data.userName,
                            userEmail: data.userEmail || '',
                            success: function () {
                                hideStatus();
                            },
                            error: function (err) {
                                showError('No se pudo unir a la sala embebida', err);
                            }
                        });
                    },
                    error: function (err) {
                        showError('Error al inicializar la sala de Zoom', err);
                    }
                });
            })
            .catch(function (err) {
                showError(
                    'No se pudo unir a la sala embebida',
                    err && err.reason ? err : (err && err.message ? err.message : String(err))
                );
            });
        })();
    </script>
@endif
</body>
</html>
