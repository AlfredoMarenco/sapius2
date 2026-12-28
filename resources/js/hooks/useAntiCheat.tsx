/**
 * Hook antifraude y política de dispositivo para Web y Electron.
 * Detecta cliente/OS, bloquea atajos de captura/DevTools/copia, monitorea pérdida de foco
 * y reporta strikes con cooldown al backend (`MAX_STRIKES = 100`).
 */
import { router, usePage } from '@inertiajs/react';
import axios from 'axios';
import React, { useEffect, useState, useCallback, useRef } from 'react';
import { createPortal } from 'react-dom';

export interface AntiCheatContext {
    screen?: string;
    screenType?: string;
    course?: string | null;
    resource?: string | null;
    locationDetail?: string | null;
}

export interface AntiCheatOptions {
    enabled?: boolean;
    watermarkText?: string;
    allowTextInputs?: boolean;
    feedbackMode?: boolean;
    context?: AntiCheatContext;
    onBlocked?: (redirectUrl?: string) => void;
}

interface StrikeKeyMeta {
    key?: string;
    code?: string;
    combo?: string;
    modifiers?: string[];
    event_type?: string;
}

// === Detección de Entorno y Metadatos de Teclas ===

function detectClient(): 'Electron' | 'Web' {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return 'Web';
    }
    const ua = (navigator.userAgent || '').toLowerCase();
    return ua.includes('electron') || Boolean((window as unknown as { electronAPI?: unknown }).electronAPI)
        ? 'Electron'
        : 'Web';
}

function detectOS(): string {
    if (typeof navigator === 'undefined') {
        return 'Unknown';
    }
    const p = (navigator.platform || navigator.userAgent || '').toLowerCase();
    if (p.includes('win')) return 'Windows';
    if (p.includes('mac')) return 'macOS';
    if (p.includes('linux')) return 'Linux';
    return 'Unknown';
}

function formatKeyLabel(key: string, code: string): string {
    if (code === 'ShiftLeft') return 'Shift Izquierdo';
    if (code === 'ShiftRight') return 'Shift Derecho';
    if (code === 'ControlLeft') return 'Ctrl Izquierdo';
    if (code === 'ControlRight') return 'Ctrl Derecho';
    if (code === 'AltLeft') return 'Alt Izquierdo';
    if (code === 'AltRight' || key === 'AltGraph') return 'AltGr';
    if (code === 'MetaLeft' || code === 'OSLeft') return 'Win/Cmd Izq';
    if (code === 'MetaRight' || code === 'OSRight') return 'Win/Cmd Der';
    if (key === 'PrintScreen' || key === 'Snapshot' || code === 'PrintScreen') return 'ImprPant';
    if (key === ' ') return 'Espacio';
    if (key.length === 1) return key.toUpperCase();
    return key || code || 'Tecla';
}

function extractKeyMeta(
    eventOrMeta?: KeyboardEvent | MouseEvent | ClipboardEvent | StrikeKeyMeta,
    fallbackCombo?: string,
): StrikeKeyMeta {
    if (!eventOrMeta) {
        return fallbackCombo ? { combo: fallbackCombo } : {};
    }

    if ('key' in eventOrMeta && 'code' in eventOrMeta && typeof (eventOrMeta as KeyboardEvent).preventDefault === 'function') {
        const e = eventOrMeta as KeyboardEvent;
        const modifiers: string[] = [];
        const isAltGraph =
            (typeof e.getModifierState === 'function' && e.getModifierState('AltGraph')) ||
            (e.ctrlKey && e.altKey);

        if (isAltGraph) {
            modifiers.push('AltGr');
        } else {
            if (e.ctrlKey) modifiers.push('Ctrl');
            if (e.altKey) modifiers.push('Alt');
        }
        if (e.shiftKey) modifiers.push('Shift');
        if (e.metaKey) modifiers.push(detectOS() === 'macOS' ? 'Cmd' : 'Win');

        const isModifierOnly = ['Shift', 'Control', 'Alt', 'AltGraph', 'Meta', 'OS'].includes(e.key);
        const parts = [...modifiers];
        const keyLabel = formatKeyLabel(e.key, e.code);

        if (isModifierOnly) {
            return {
                key: e.key,
                code: e.code,
                modifiers,
                combo: modifiers.length > 1 ? modifiers.join(' + ') : keyLabel,
                event_type: e.type,
            };
        }

        if (keyLabel && !parts.includes(keyLabel)) {
            parts.push(keyLabel);
        }

        return {
            key: e.key,
            code: e.code,
            modifiers,
            combo: parts.join(' + ') || fallbackCombo,
            event_type: e.type,
        };
    }

    if ('type' in eventOrMeta && typeof (eventOrMeta as Event).preventDefault === 'function') {
        const ev = eventOrMeta as Event;
        const defaultCombo =
            ev.type === 'contextmenu'
                ? 'Clic Derecho'
                : ev.type === 'copy'
                  ? 'Copiar'
                  : ev.type === 'cut'
                    ? 'Cortar'
                    : ev.type === 'paste'
                      ? 'Pegar'
                      : fallbackCombo;
        return {
            combo: fallbackCombo || defaultCombo,
            event_type: ev.type,
        };
    }

    return eventOrMeta as StrikeKeyMeta;
}

interface AntiCheatAuthUser {
    id?: number | string;
    name?: string;
    nombre_completo?: string;
    email?: string;
    username?: string;
    strikes?: number;
    role?: string;
    is_blocked?: boolean;
}

const MAX_STRIKES = 100;
const STRIKE_COOLDOWN_MS = 1500;
const STYLE_ELEMENT_ID = 'sapius-anticheat-styles';

/**
 * Detects mobile/tablet touch devices (including iPadOS in Desktop Mode)
 * while explicitly preserving Windows/Linux desktops and the Electron app.
 */
export function isRestrictedTouchDevice(): boolean {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return false;
    }

    const ua = (navigator.userAgent || '').toLowerCase();
    const isElectron =
        ua.includes('electron') ||
        Boolean((window as unknown as { electronAPI?: unknown }).electronAPI);

    if (isElectron) {
        return false;
    }

    const isWindowsDesktop = ua.includes('windows nt');
    const isLinuxDesktop = ua.includes('linux') && !ua.includes('android');
    const isDesktopOs = isWindowsDesktop || isLinuxDesktop;

    if (isDesktopOs) {
        return false;
    }

    const maxTouchPoints = navigator.maxTouchPoints ?? 0;
    const isMobileUa =
        /ipad|android|iphone|ipod|mobile|blackberry|webos|windows phone|opera mini/.test(ua);

    return maxTouchPoints > 1 || isMobileUa;
}

/**
 * Sets the `is_touch_device=1` cookie and redirects restricted touch devices to `/no-access`.
 */
export function enforceDesktopDevicePolicy(): boolean {
    if (!isRestrictedTouchDevice()) {
        return false;
    }

    if (typeof document !== 'undefined') {
        document.cookie = 'is_touch_device=1; path=/; max-age=86400; SameSite=Lax';
    }

    if (typeof window !== 'undefined' && window.location.pathname !== '/no-access') {
        window.location.replace('/no-access');
    }

    return true;
}

function isEditableTarget(target: EventTarget | null): boolean {
    if (!target || !(target instanceof HTMLElement)) {
        return false;
    }

    const tag = target.tagName.toUpperCase();

    if (tag === 'TEXTAREA' || target.isContentEditable) {
        return true;
    }

    if (tag === 'INPUT') {
        const inputType = ((target as HTMLInputElement).type || 'text').toLowerCase();

        return !['radio', 'checkbox', 'button', 'submit', 'file', 'hidden'].includes(inputType);
    }

    return Boolean(target.closest('textarea, [contenteditable="true"]'));
}

// === Hook Principal: useAntiCheat ===

export function useAntiCheat(options: AntiCheatOptions = {}) {
    const {
        enabled = true,
        watermarkText = '',
        allowTextInputs = false,
        feedbackMode = false,
        context,
        onBlocked,
    } = options;

    const contextRef = useRef<AntiCheatContext | undefined>(context);

    useEffect(() => {
        contextRef.current = context;
    }, [context]);

    const page = usePage();
    const authUser = (page.props as { auth?: { user?: AntiCheatAuthUser | null } })?.auth?.user;
    const initialStrikes = Number(authUser?.strikes ?? 0);

    const safeInitialStrikes = Number.isFinite(initialStrikes) ? initialStrikes : 0;

    const [isWindowBlurred, setIsWindowBlurred] = useState(false);
    const [isModifierHeld, setIsModifierHeld] = useState(false);
    const [prevAuthStrikes, setPrevAuthStrikes] = useState<number>(safeInitialStrikes);
    const [strikeCount, setStrikeCount] = useState<number>(safeInitialStrikes);
    const [showWarning, setShowWarning] = useState(false);
    const [warningMessage, setWarningMessage] = useState('');
    const [unlockCountdown, setUnlockCountdown] = useState<number | null>(null);
    const [fullscreenEl, setFullscreenEl] = useState<Element | null>(null);

    useEffect(() => {
        if (typeof document === 'undefined') {
            return;
        }
        const syncFullscreen = () => {
            setFullscreenEl(document.fullscreenElement);
        };
        document.addEventListener('fullscreenchange', syncFullscreen);
        return () => document.removeEventListener('fullscreenchange', syncFullscreen);
    }, []);

    if (safeInitialStrikes !== prevAuthStrikes) {
        setPrevAuthStrikes(safeInitialStrikes);
        setStrikeCount(safeInitialStrikes);
    }

    const lastStrikeAtRef = useRef<number>(0);
    const lastStrikeActionRef = useRef<string>('');
    const lastModifierDownAtRef = useRef<number>(0);
    const hasWindowFocusRef = useRef<boolean>(
        typeof document !== 'undefined' ? document.hasFocus() : true,
    );
    const isMouseInsideRef = useRef<boolean>(true);
    const fullscreenGraceUntilRef = useRef<number>(0);
    const strikeCountRef = useRef<number>(safeInitialStrikes);
    const focusTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        strikeCountRef.current = strikeCount;
    }, [strikeCount]);

    const activateInstantDomShield = useCallback(() => {
        if (typeof document !== 'undefined') {
            document.documentElement.setAttribute('data-anticheat-shield', 'active');
            document.querySelectorAll('video, audio').forEach((el) => {
                try {
                    (el as HTMLMediaElement).pause();
                } catch {
                    // Ignorar errores de reproducción
                }
            });
            void document.documentElement.offsetHeight;
        }
    }, []);

    const releaseInstantDomShield = useCallback(() => {
        if (typeof document !== 'undefined') {
            document.documentElement.removeAttribute('data-anticheat-shield');
        }
    }, []);

    const clearClipboard = useCallback(() => {
        try {
            if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
                navigator.clipboard.writeText('').catch(() => {});
            }
        } catch {
            // Ignorar si el navegador restringe acceso sin foco
        }
    }, []);

    const registerStrike = useCallback(
        async (
            reason: string,
            action = 'Restricted Key / Modifier',
            eventOrMeta?: KeyboardEvent | MouseEvent | ClipboardEvent | StrikeKeyMeta,
            fallbackCombo?: string,
        ) => {
            const now = Date.now();
            const keyMeta = extractKeyMeta(eventOrMeta, fallbackCombo);
            const ctx = contextRef.current || {};
            const currentUrl =
                typeof window !== 'undefined'
                    ? `${window.location.pathname}${window.location.search}`
                    : '';

            // Mostrar bloqueo y alerta de inmediato en 0ms antes de esperar la red
            activateInstantDomShield();
            setWarningMessage(
                feedbackMode
                    ? `Actividad crítica detectada (${reason}). Verificando seguridad de tu cuenta...`
                    : `Actividad no permitida (${reason}). Registrando incidencia (${strikeCountRef.current}/${MAX_STRIKES} pts)...`,
            );
            setShowWarning(true);

            const highSeverityActions = [
                'Browser Screenshot',
                'Snipping Tool',
                'Mac Screenshot',
                'PrintScreen',
                'Screen Capture',
                'DevTools',
                'F12',
                'Copy',
                'Shortcut Print',
                'Save',
            ];
            const isUpgradeFromModifier =
                ['Restricted Key / Modifier', 'Shift'].includes(lastStrikeActionRef.current) &&
                highSeverityActions.includes(action);

            // Antirrebote para combinaciones de varias teclas (permite escalar si primero se detectó solo el modificador)
            if (!isUpgradeFromModifier && now - lastStrikeAtRef.current < STRIKE_COOLDOWN_MS) {
                return;
            }

            lastStrikeAtRef.current = now;
            lastStrikeActionRef.current = action;

            try {
                const response = await axios.post('/alumno/strike', {
                    reason,
                    action,
                    details: reason,
                    feedback_mode: Boolean(feedbackMode),
                    feedbackMode: Boolean(feedbackMode),
                    key: keyMeta.key ?? null,
                    code: keyMeta.code ?? null,
                    combo: keyMeta.combo ?? null,
                    modifiers: keyMeta.modifiers ?? [],
                    event_type: keyMeta.event_type ?? null,
                    screen: ctx.screen ?? (typeof document !== 'undefined' ? document.title : null),
                    screen_type: ctx.screenType ?? null,
                    course: ctx.course ?? null,
                    resource: ctx.resource ?? null,
                    location_detail: ctx.locationDetail ?? null,
                    url: currentUrl,
                    client: detectClient(),
                    os: detectOS(),
                });
                const data = response.data || {};
                const maxAllowed = Number(data.max_strikes ?? MAX_STRIKES);
                const serverStrikes = Number(data.strikes ?? strikeCountRef.current);
                strikeCountRef.current = serverStrikes;
                setStrikeCount(serverStrikes);

                const isBlocked =
                    Boolean(data.blocked) ||
                    data.status === 'blocked' ||
                    serverStrikes >= maxAllowed;

                if (isBlocked) {
                    const targetUrl = data.redirect || '/alumno/cuenta-bloqueada';

                    if (onBlocked) {
                        onBlocked(targetUrl);
                    } else {
                        router.visit(targetUrl);
                    }
                } else {
                    setWarningMessage(
                        `Actividad no permitida (${reason}). Puntaje acumulado: ${serverStrikes}/${maxAllowed} pts. Al llegar a ${maxAllowed} pts, tu cuenta será suspendida.`,
                    );
                    setShowWarning(true);
                }
            } catch (error: unknown) {
                const axiosErr = error as {
                    response?: { status?: number; data?: { redirect?: string } };
                };

                if (axiosErr?.response?.status === 403) {
                    const redirectUrl =
                        axiosErr.response?.data?.redirect || '/alumno/cuenta-bloqueada';

                    if (onBlocked) {
                        onBlocked(redirectUrl);
                    } else {
                        router.visit(redirectUrl);
                    }
                }
            }
        },
        [activateInstantDomShield, feedbackMode, onBlocked],
    );

    const isBlurred = isWindowBlurred || isModifierHeld || showWarning;

    useEffect(() => {
        if (!isBlurred) {
            releaseInstantDomShield();
        }
    }, [isBlurred, releaseInstantDomShield]);

    useEffect(() => {
        if (unlockCountdown === null) {
            return;
        }

        if (unlockCountdown <= 0) {
            setShowWarning(false);
            setIsWindowBlurred(false);
            setIsModifierHeld(false);
            setUnlockCountdown(null);
            releaseInstantDomShield();
            return;
        }

        const timer = window.setTimeout(() => {
            if (typeof document !== 'undefined' && (!document.hasFocus() || document.hidden)) {
                setUnlockCountdown(null);
                return;
            }
            setUnlockCountdown((prev) => (prev !== null ? prev - 1 : null));
        }, 1000);

        return () => window.clearTimeout(timer);
    }, [unlockCountdown, releaseInstantDomShield]);

    // Enforce desktop policy and inject permanent anti-cheat stylesheet when enabled
    useEffect(() => {
        if (typeof document === 'undefined') {
            return;
        }

        const existingStyle = document.getElementById(STYLE_ELEMENT_ID);

        if (!enabled) {
            if (existingStyle) {
                existingStyle.remove();
            }

            return;
        }

        enforceDesktopDevicePolicy();

        const styleEl = existingStyle || document.createElement('style');
        styleEl.id = STYLE_ELEMENT_ID;
        styleEl.textContent = `
            html, body, body * {
                -webkit-user-select: none;
                -moz-user-select: none;
                -ms-user-select: none;
                user-select: none;
                -webkit-user-drag: none;
            }
            ${
                allowTextInputs
                    ? `
            input, textarea, [contenteditable="true"], [contenteditable="true"] * {
                -webkit-user-select: text !important;
                -moz-user-select: text !important;
                -ms-user-select: text !important;
                user-select: text !important;
            }
            `
                    : ''
            }
            html[data-anticheat-shield="active"] main:not(:has([data-anticheat-portal="true"])) {
                filter: blur(28px) !important;
                user-select: none !important;
                pointer-events: none !important;
            }
            html[data-anticheat-shield="active"] :fullscreen,
            html[data-anticheat-shield="active"] :-webkit-full-screen,
            html[data-anticheat-shield="active"] [data-anticheat-portal="true"] {
                filter: none !important;
                pointer-events: auto !important;
            }
            html[data-anticheat-shield="active"] .anticheat-blackout,
            html[data-anticheat-shield="active"] main canvas,
            html[data-anticheat-shield="active"] main video {
                display: none !important;
                opacity: 0 !important;
                visibility: hidden !important;
                filter: blur(32px) !important;
                transition: none !important;
                animation: none !important;
            }
            #sapius-instant-shield {
                display: none;
                opacity: 0;
                visibility: hidden;
                transition: none !important;
                animation: none !important;
            }
            html[data-anticheat-shield="active"] #sapius-instant-shield {
                display: flex !important;
                opacity: 1 !important;
                visibility: visible !important;
            }
            @media print {
                body * {
                    visibility: hidden !important;
                }
            }
        `;

        if (!existingStyle) {
            document.head.appendChild(styleEl);
        }

        return () => {
            const el = document.getElementById(STYLE_ELEMENT_ID);

            if (el) {
                el.remove();
            }
        };
    }, [enabled, allowTextInputs]);

    useEffect(() => {
        if (!enabled) {
            releaseInstantDomShield();

            return;
        }

        const isPrintScreenEvent = (e: KeyboardEvent): boolean => {
            return (
                e.key === 'PrintScreen' ||
                e.code === 'PrintScreen' ||
                e.key === 'Snapshot' ||
                e.keyCode === 44
            );
        };

        const buildPrintScreenReason = (e: KeyboardEvent): string => {
            if (e.ctrlKey && e.altKey) {
                return 'Intento de captura de pantalla (Ctrl+Alt+ImprPant)';
            }

            if (e.altKey) {
                return 'Intento de captura de pantalla (Alt+ImprPant)';
            }

            if (e.ctrlKey) {
                return 'Intento de captura de pantalla (Ctrl+ImprPant)';
            }

            return 'Intento de captura de pantalla (ImprPant)';
        };

        const isAllowedInputContainer = (target: EventTarget | null): boolean =>
            target instanceof HTMLElement &&
            Boolean(target.closest('[data-anticheat-allow-input="true"]'));

        // 1. Deshabilitar Click Derecho
        const handleContextMenu = (e: MouseEvent) => {
            if (isAllowedInputContainer(e.target)) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            activateInstantDomShield();
            registerStrike('Intento de clic derecho detectado', 'Right Click', e);
        };

        // 2. Bloqueo de teclas de captura, DevTools y modificadores (fase capture)
        const handleKeyDown = (e: KeyboardEvent) => {
            const keyLower = (e.key || '').toLowerCase();
            const inAllowedContainer = isAllowedInputContainer(e.target);
            const editable = inAllowedContainer || (allowTextInputs && isEditableTarget(e.target));
            const isAltGraph =
                (typeof e.getModifierState === 'function' && e.getModifierState('AltGraph')) ||
                (e.ctrlKey && e.altKey);

            // 2a. ImprPant / PrintScreen (bloqueado siempre, incluso dentro de inputs)
            if (isPrintScreenEvent(e)) {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                setIsModifierHeld(true);
                clearClipboard();

                if (!e.repeat) {
                    registerStrike(buildPrintScreenReason(e), 'PrintScreen', e);
                }

                return;
            }

            // 2b. F12 DevTools (bloqueado siempre, incluso dentro de inputs)
            if (e.key === 'F12') {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();

                if (!e.repeat) {
                    registerStrike('Intento de abrir consola (F12)', 'F12', e);
                }

                return;
            }

            // 2c. DevTools con combinación (Ctrl/Cmd + Shift + I/J/C) y captura de navegador (Ctrl/Cmd + Shift + S)
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && ['i', 'j', 'c', 's'].includes(keyLower)) {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                setIsModifierHeld(true);

                if (!e.repeat) {
                    registerStrike(
                        keyLower === 's'
                            ? 'Intento de captura de pantalla del navegador (Ctrl+Shift+S)'
                            : `Intento de inspeccionar elemento (Ctrl+Shift+${keyLower.toUpperCase()})`,
                        keyLower === 's' ? 'Browser Screenshot' : 'DevTools',
                        e,
                    );
                }

                return;
            }

            // 2c-bis. Windows Game Bar (Win+G / Win+Alt+R)
            if (e.metaKey && (keyLower === 'g' || (e.altKey && keyLower === 'r'))) {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                setIsModifierHeld(true);
                clearClipboard();

                if (!e.repeat) {
                    registerStrike(
                        keyLower === 'g'
                            ? 'Intento de grabación/captura de pantalla (Win+G)'
                            : 'Intento de grabación/captura de pantalla (Win+Alt+R)',
                        'Screen Capture',
                        e,
                    );
                }

                return;
            }

            // 2d. Imprimir, Guardar, Ver código fuente (Ctrl/Cmd + P/S/U) (bloqueado siempre; excluye AltGr)
            if ((e.ctrlKey || e.metaKey) && !isAltGraph && ['p', 's', 'u'].includes(keyLower)) {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                setIsModifierHeld(true);
                clearClipboard();

                if (!e.repeat) {
                    const actionMap: Record<string, string> = {
                        p: 'Shortcut Print',
                        s: 'Save',
                        u: 'View Source',
                    };
                    const reasonMap: Record<string, string> = {
                        p: 'Intento de imprimir contenido (Ctrl+P)',
                        s: 'Intento de guardar contenido (Ctrl+S)',
                        u: 'Intento de ver código fuente (Ctrl+U)',
                    };
                    registerStrike(reasonMap[keyLower], actionMap[keyLower], e);
                }

                return;
            }

            // CRÍTICO: Evaluar editable target ANTES del bloqueo de teclas modificadoras (Shift, Alt, AltGraph, Meta)
            // para permitir escritura normal, mayúsculas, acentos y `@` con AltGr sin falsos positivos.
            if (editable) {
                return;
            }

            // 2e. F11 fuera de inputs editables
            if (e.key === 'F11') {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();

                if (!e.repeat) {
                    registerStrike('Uso de tecla restringida (F11)', 'Restricted Key / Modifier', e);
                }

                return;
            }

            // 2f. Recortes de Windows / Capturas de Mac (Win+Shift+S / Cmd+Shift+3/4/5)
            if (e.metaKey && e.shiftKey && ['s', '3', '4', '5'].includes(keyLower)) {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                setIsModifierHeld(true);
                clearClipboard();

                if (!e.repeat) {
                    registerStrike(
                        'Intento de captura de pantalla (Herramienta de recorte)',
                        e.metaKey && keyLower === 's' ? 'Snipping Tool' : 'Mac Screenshot',
                        e,
                    );
                }

                return;
            }

            // 2g. Atajos de extracción con Ctrl / Cmd (C, X, V, A) fuera de inputs editables
            if ((e.ctrlKey || e.metaKey) && ['c', 'x', 'v', 'a'].includes(keyLower)) {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                setIsModifierHeld(true);
                clearClipboard();

                if (!e.repeat) {
                    const actionMap: Record<string, string> = {
                        c: 'Copy',
                        x: 'Cut',
                        v: 'Paste',
                        a: 'Shortcut Select All',
                    };
                    registerStrike(
                        `Intento de copiar o extraer contenido (Ctrl+${keyLower.toUpperCase()})`,
                        actionMap[keyLower],
                        e,
                    );
                }

                return;
            }

            // 2h. Bloqueo de teclas modificadoras fuera de inputs editables (Shift, Control, Alt, AltGraph, Meta)
            const isControlPress =
                e.key === 'Control' || (e.code && e.code.startsWith('Control')) || e.ctrlKey;
            const isAltPress =
                e.key === 'Alt' ||
                e.key === 'AltGraph' ||
                (e.code && e.code.startsWith('Alt')) ||
                e.altKey;
            const isMetaPress =
                e.key === 'Meta' ||
                e.key === 'OS' ||
                (e.code && (e.code.startsWith('Meta') || e.code.startsWith('OS'))) ||
                e.metaKey;
            const isShiftPress =
                e.key === 'Shift' || (e.code && e.code.startsWith('Shift')) || e.shiftKey;

            if (isControlPress || isAltPress || isMetaPress || isShiftPress) {
                lastModifierDownAtRef.current = Date.now();
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                setIsModifierHeld(true);
                clearClipboard();

                if (!e.repeat) {
                    if (isControlPress && isAltPress) {
                        registerStrike(
                            'Intento de combinación de captura bloqueada (Ctrl+Alt)',
                            'Restricted Key / Modifier',
                            e,
                        );
                    } else if (isControlPress) {
                        registerStrike('Uso de tecla bloqueada (Ctrl)', 'Restricted Key / Modifier', e);
                    } else if (isAltPress) {
                        registerStrike(
                            'Uso de tecla bloqueada (Alt / AltGr)',
                            'Restricted Key / Modifier',
                            e,
                        );
                    } else if (isMetaPress) {
                        registerStrike(
                            'Uso de tecla de sistema bloqueada (Windows/Cmd)',
                            'Restricted Key / Modifier',
                            e,
                        );
                    } else {
                        registerStrike('Uso de tecla bloqueada (Shift)', 'Shift', e);
                    }
                }
            }
        };

        // 2i. Capturar keyup (crítico en Windows donde PrintScreen sólo dispara keyup)
        const handleKeyUp = (e: KeyboardEvent) => {
            if (isPrintScreenEvent(e)) {
                e.preventDefault();
                e.stopPropagation();
                activateInstantDomShield();
                clearClipboard();
                registerStrike(buildPrintScreenReason(e), 'PrintScreen', e);
            }

            if (!e.ctrlKey && !e.altKey && !e.metaKey && !e.shiftKey) {
                setIsModifierHeld(false);
            }
        };

        // 3. Detección de pérdida de foco / cambio de pestaña / herramienta externa
        const handleVisibilityChange = () => {
            if (document.hidden) {
                activateInstantDomShield();
                setIsWindowBlurred(true);
            }
        };

        const handleBlur = () => {
            if (document.activeElement?.tagName === 'IFRAME') {
                return;
            }

            if (Date.now() < fullscreenGraceUntilRef.current && !document.hidden) {
                return;
            }

            if (focusTimeoutRef.current) {
                clearTimeout(focusTimeoutRef.current);
                focusTimeoutRef.current = null;
            }

            hasWindowFocusRef.current = false;
            activateInstantDomShield();
            setIsWindowBlurred(true);
            setUnlockCountdown(null);

            if (Date.now() - lastModifierDownAtRef.current < 2000) {
                lastModifierDownAtRef.current = 0;
                registerStrike(
                    'Intento de captura o grabación de pantalla (Ctrl/Win+Shift+S)',
                    'Screen Capture',
                    { event_type: 'blur', combo: 'Win/Ctrl + Shift + S (Pérdida de foco)' },
                );
            }
        };

        const handleMouseLeave = () => {
            if (typeof document !== 'undefined' && document.hasFocus() && !document.hidden) {
                return;
            }
            isMouseInsideRef.current = false;
            activateInstantDomShield();
            setIsWindowBlurred(true);
            setUnlockCountdown(null);
        };

        const handleMouseEnter = () => {
            isMouseInsideRef.current = true;
        };

        const handlePointerActivity = () => {
            isMouseInsideRef.current = true;
        };

        const handleFullscreenTransition = () => {
            fullscreenGraceUntilRef.current = Date.now() + 1600;
            isMouseInsideRef.current = true;
            hasWindowFocusRef.current = true;
            if (!document.hidden) {
                setIsWindowBlurred(false);
                releaseInstantDomShield();
            }
        };

        const handleWindowResize = () => {
            if (!document.hidden) {
                fullscreenGraceUntilRef.current = Math.max(fullscreenGraceUntilRef.current, Date.now() + 800);
                isMouseInsideRef.current = true;
            }
        };

        const handleFocus = () => {
            hasWindowFocusRef.current = true;
        };

        // 4. Prevenir copiar, cortar, pegar, seleccionar y arrastrar
        const handleCopyOrCut = (e: ClipboardEvent) => {
            if (isAllowedInputContainer(e.target)) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            activateInstantDomShield();
            clearClipboard();
            registerStrike(
                e.type === 'cut' ? 'Intento de cortar contenido' : 'Intento de copiar contenido',
                e.type === 'cut' ? 'Cut' : 'Copy',
                e,
            );
        };

        const handlePaste = (e: ClipboardEvent) => {
            if (isAllowedInputContainer(e.target) || (allowTextInputs && isEditableTarget(e.target))) {
                return;
            }

            e.preventDefault();
            e.stopPropagation();
            activateInstantDomShield();
            clearClipboard();
            registerStrike('Intento de pegar contenido', 'Paste', e);
        };

        const handleSelectStart = (e: Event) => {
            if (isAllowedInputContainer(e.target) || (allowTextInputs && isEditableTarget(e.target))) {
                return;
            }

            e.preventDefault();
        };

        const handleDragStart = (e: DragEvent) => {
            if (isAllowedInputContainer(e.target) || (allowTextInputs && isEditableTarget(e.target))) {
                return;
            }

            e.preventDefault();
        };

        window.addEventListener('keydown', handleKeyDown, { capture: true });
        window.addEventListener('keyup', handleKeyUp, { capture: true });
        document.addEventListener('contextmenu', handleContextMenu, { capture: true });
        document.addEventListener('visibilitychange', handleVisibilityChange);
        window.addEventListener('blur', handleBlur);
        window.addEventListener('focus', handleFocus);
        document.documentElement.addEventListener('mouseleave', handleMouseLeave);
        document.documentElement.addEventListener('mouseenter', handleMouseEnter);
        window.addEventListener('pointermove', handlePointerActivity, { passive: true });
        window.addEventListener('mousemove', handlePointerActivity, { passive: true });
        window.addEventListener('pointerdown', handlePointerActivity, { passive: true });
        window.addEventListener('mousedown', handlePointerActivity, { passive: true });
        document.addEventListener('fullscreenchange', handleFullscreenTransition);
        document.addEventListener('webkitfullscreenchange', handleFullscreenTransition);
        window.addEventListener('resize', handleWindowResize);
        document.addEventListener('copy', handleCopyOrCut, { capture: true });
        document.addEventListener('cut', handleCopyOrCut, { capture: true });
        document.addEventListener('paste', handlePaste, { capture: true });
        document.addEventListener('selectstart', handleSelectStart, { capture: true });
        document.addEventListener('dragstart', handleDragStart, { capture: true });

        const focusWatchInterval = window.setInterval(() => {
            if (document.hidden || !document.hasFocus()) {
                if (Date.now() < fullscreenGraceUntilRef.current && !document.hidden) {
                    return;
                }
                const wasFocused = hasWindowFocusRef.current;
                hasWindowFocusRef.current = false;
                activateInstantDomShield();
                setIsWindowBlurred(true);
                setUnlockCountdown(null);

                if (wasFocused && Date.now() - lastModifierDownAtRef.current < 2000) {
                    lastModifierDownAtRef.current = 0;
                    registerStrike(
                        'Intento de captura o grabación de pantalla (Ctrl/Win+Shift+S)',
                        'Screen Capture',
                        { event_type: 'blur', combo: 'Win/Ctrl + Shift + S (Pérdida de foco)' },
                    );
                }
            } else {
                hasWindowFocusRef.current = true;
            }
        }, 250);

        return () => {
            window.clearInterval(focusWatchInterval);
            document.documentElement.removeEventListener('mouseleave', handleMouseLeave);
            document.documentElement.removeEventListener('mouseenter', handleMouseEnter);
            window.removeEventListener('pointermove', handlePointerActivity);
            window.removeEventListener('mousemove', handlePointerActivity);
            window.removeEventListener('pointerdown', handlePointerActivity);
            window.removeEventListener('mousedown', handlePointerActivity);
            document.removeEventListener('fullscreenchange', handleFullscreenTransition);
            document.removeEventListener('webkitfullscreenchange', handleFullscreenTransition);
            window.removeEventListener('resize', handleWindowResize);
            if (focusTimeoutRef.current) {
                clearTimeout(focusTimeoutRef.current);
            }

            releaseInstantDomShield();
            window.removeEventListener('keydown', handleKeyDown, { capture: true });
            window.removeEventListener('keyup', handleKeyUp, { capture: true });
            document.removeEventListener('contextmenu', handleContextMenu, { capture: true });
            document.removeEventListener('visibilitychange', handleVisibilityChange);
            window.removeEventListener('blur', handleBlur);
            window.removeEventListener('focus', handleFocus);
            document.removeEventListener('copy', handleCopyOrCut, { capture: true });
            document.removeEventListener('cut', handleCopyOrCut, { capture: true });
            document.removeEventListener('paste', handlePaste, { capture: true });
            document.removeEventListener('selectstart', handleSelectStart, { capture: true });
            document.removeEventListener('dragstart', handleDragStart, { capture: true });
        };
    }, [
        allowTextInputs,
        activateInstantDomShield,
        clearClipboard,
        enabled,
        registerStrike,
        releaseInstantDomShield,
    ]);

    // Componente de Marca de Agua Forense Dinámica
    const Watermark = () => {
        if (!enabled || !watermarkText || typeof document === 'undefined') {
            return null;
        }

        const emailOrText = authUser?.email || authUser?.username || watermarkText;
        const userId = authUser?.id ?? '0';
        const todayStr = new Date().toLocaleDateString('es-MX');
        const brandLine = 'SAPIUS® · PROPIEDAD INTELECTUAL · PROHIBIDA SU REPRODUCCIÓN';
        const studentLine = `LICENCIA PERSONAL: ${emailOrText} · ID #${userId} · ${todayStr}`;

        const marks = Array.from({ length: 24 });
        const portalTarget = fullscreenEl || document.body;

        return createPortal(
            <div
                data-anticheat-portal="true"
                className={`pointer-events-none fixed inset-0 z-50 flex flex-wrap items-center justify-around overflow-hidden transition-opacity ${
                    isBlurred ? 'opacity-25' : 'opacity-[0.075]'
                }`}
            >
                {marks.map((_, i) => (
                    <div
                        key={i}
                        className="m-7 -rotate-30 whitespace-nowrap text-center font-extrabold tracking-wider text-black dark:text-white"
                    >
                        <div className="text-[11px] md:text-xs">{brandLine}</div>
                        <div className="text-[10px] md:text-[11px] opacity-90">{studentLine}</div>
                    </div>
                ))}
            </div>,
            portalTarget,
        );
    };

    // Componente de Alerta de Strike y Escudo de Protección (Membretada Sapius)
    const StrikeAlert = () => {
        if (!enabled || typeof document === 'undefined') {
            return null;
        }

        const portalTarget = fullscreenEl || document.body;

        return createPortal(
            <div data-anticheat-portal="true">
                {/* Escudo instantáneo de 0ms controlado por CSS puro antes de que React re-renderice */}
                <div
                    id="sapius-instant-shield"
                    className="fixed inset-0 z-[99980] flex select-none flex-col items-center justify-center bg-[#052442] px-4 text-white"
                >
                    <h2 className="mb-3 text-center text-2xl font-black text-white md:text-4xl">
                        🔒 Contenido Protegido
                    </h2>
                    <p className="max-w-xl text-center text-sm text-white/80 md:text-base">
                        Protección activa contra capturas y grabaciones de pantalla.
                    </p>
                </div>
                {showWarning ? (
                    <div className="fixed inset-0 z-[99999] flex select-none flex-col items-center justify-center bg-[#052442]/95 px-4 text-white backdrop-blur-md">
                        <img
                            src="https://sapius.com.mx/img/logo-sapius.png"
                            alt="Logo Sapius"
                            draggable={false}
                            className="mb-8 max-w-[200px] drop-shadow-lg"
                        />

                        <h2 className="mb-6 flex items-center gap-3 text-center text-3xl font-black text-white md:text-5xl">
                            <span className="text-5xl">⚠️</span> Acción no permitida
                        </h2>

                        <p className="mb-6 max-w-3xl text-center text-lg font-light leading-relaxed md:text-2xl">
                            El contenido de este panel está protegido.
                            <br />
                            Está{' '}
                            <strong>
                                prohibido el uso de teclas de comando (Ctrl, Alt, Windows, ImprPant)
                            </strong>{' '}
                            y el <strong>clic derecho</strong> mientras navegas en el contenido, así
                            como realizar capturas de pantalla o copiar texto.
                        </p>

                        <div className="mb-8 max-w-2xl rounded-xl border border-[#ffeb3b]/30 bg-[#ffeb3b]/10 p-6 text-center">
                            <p className="text-xl font-bold text-[#ffeb3b] md:text-2xl">
                                {warningMessage}
                            </p>
                            <p className="mt-2 text-sm text-white/70">
                                Las acciones accidentales suman puntos según su gravedad, y al alcanzar{' '}
                                {MAX_STRIKES} pts tu cuenta será bloqueada ({strikeCount}/
                                {MAX_STRIKES} pts).
                            </p>
                        </div>

                        <button
                            type="button"
                            disabled={unlockCountdown !== null}
                            onClick={() => {
                                isMouseInsideRef.current = true;
                                setUnlockCountdown(5);
                            }}
                            className="cursor-pointer rounded-full bg-[#e11d48] px-8 py-4 text-lg font-bold text-white shadow-lg transition-colors hover:bg-rose-700 hover:shadow-rose-900/50 disabled:cursor-not-allowed disabled:opacity-70"
                        >
                            {unlockCountdown !== null
                                ? `Verificando ventana segura... (${unlockCountdown}s) — Mantén el cursor dentro`
                                : 'Entendido, reanudar lectura (5s)'}
                        </button>
                    </div>
                ) : isWindowBlurred ? (
                    <div className="fixed inset-0 z-[99990] flex select-none flex-col items-center justify-center bg-[#052442]/95 px-4 text-white backdrop-blur-md">
                        <h2 className="mb-4 text-center text-2xl font-black text-white md:text-4xl">
                            🔒 Contenido Protegido
                        </h2>
                        <p className="mb-8 max-w-2xl text-center text-base text-white/90 md:text-xl">
                            Se detectó una ventana o herramienta externa activa, o el cursor salió del
                            área protegida. Las capturas y grabaciones de pantalla están bloqueadas en
                            Sapius.
                        </p>
                        <button
                            type="button"
                            disabled={unlockCountdown !== null}
                            onClick={() => {
                                isMouseInsideRef.current = true;
                                setUnlockCountdown(2);
                            }}
                            className="cursor-pointer rounded-full bg-[#e11d48] px-8 py-4 text-base font-bold text-white shadow-lg transition-colors hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-70 md:text-lg"
                        >
                            {unlockCountdown !== null
                                ? `Verificando ventana segura... (${unlockCountdown}s)`
                                : 'Reanudar contenido (2s)'}
                        </button>
                    </div>
                ) : null}
            </div>,
            portalTarget,
        );
    };

    return {
        isBlurred,
        strikeCount,
        maxStrikes: MAX_STRIKES,
        Watermark,
        StrikeAlert,
    };
}
