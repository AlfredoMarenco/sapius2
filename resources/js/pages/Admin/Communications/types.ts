export interface CommunicationCategory {
    id: number;
    name: string;
    slug: string;
    color: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    templates_count: number;
}

export interface TemplateVariableDef {
    key: string;
    label: string;
    source: 'student' | 'custom' | string;
    required: boolean;
    default_value?: string;
}

export interface CommunicationTemplate {
    id: number;
    category_id: number | null;
    category_name: string | null;
    category_color: string | null;
    name: string;
    subject: string;
    body_html: string;
    variables: TemplateVariableDef[];
    notes: string | null;
    is_active: boolean;
    source_filename: string | null;
    updated_at: string | null;
}

export interface CommunicationVisualSetting {
    id?: number;
    logo_url: string | null;
    primary_color: string;
    accent_color: string;
    background_color: string;
    surface_color: string;
    text_color: string;
    font_family: string;
    header_title: string | null;
    header_subtitle: string | null;
    show_accent_bar: boolean;
    show_header_badge: boolean;
    header_badge_text: string | null;
    banner_image_url: string | null;
    signature_html: string | null;
    footer_html: string | null;
}

export interface MailServiceStatus {
    configured: boolean;
    mailer: string;
    from_address: string | null;
    from_name: string | null;
    message: string;
}

export interface StudentSearchResult {
    id: number;
    name: string;
    first_name: string;
    last_name: string;
    email: string;
    username: string;
    phone: string;
    folio: string;
    university: string;
    specialty: string;
    exam_date: string;
    course_name: string;
    variables: Record<string, string>;
}

export interface CommunicationLogItem {
    id: number;
    status: 'draft' | 'sent' | 'failed';
    template_id: number | null;
    template_name: string | null;
    student_user_id: number | null;
    recipient_name: string;
    recipient_email: string;
    subject: string;
    body_html: string;
    rendered_html: string;
    variables_payload: Record<string, string>;
    admin_user_id: number;
    admin_name: string;
    admin_email: string | null;
    mailer_used: string | null;
    error_message: string | null;
    sent_at: string | null;
    created_at: string | null;
}

export interface DocxCandidate {
    name: string;
    subject: string;
    suggested_category: string | null;
    body_html: string;
    variables: TemplateVariableDef[];
    selected?: boolean;
    category_id?: number | null;
}

export interface SystemEmailTemplateCandidate {
    system_key: string;
    source_tag: string;
    category: string;
    name: string;
    description: string;
    is_customized: boolean;
    subject: string;
    body_html: string;
    variables: TemplateVariableDef[];
}

function escapeHtml(raw: string): string {
    return raw
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function toAbsoluteClientUrl(url?: string | null): string | null {
    if (!url || !url.trim()) return null;
    const trimmed = url.trim();
    if (trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
        return trimmed;
    }
    if (typeof window !== 'undefined' && window.location?.origin) {
        return `${window.location.origin}/${trimmed.replace(/^\/+/, '')}`;
    }
    return trimmed;
}

function applyEmailInlineStylesClient(
    html: string,
    primary: string,
    accent: string,
    textColor: string,
): string {
    if (!html.trim()) return '';
    const withButtons = html.replace(
        /<p\s+style="[^"]*text-align:\s*center[^"]*"\s*>\s*<a\s+([^>]*?)>(.*?)<\/a>\s*<\/p>/gis,
        (_match, rawAttrs: string, label: string) => {
            const attrs = rawAttrs.replace(/\s*style\s*=\s*(?:"[^"]*"|'[^']*')/gi, '').trim();
            return `<p style="margin:24px 0;text-align:center;"><a style="display:inline-block;padding:13px 30px;border-radius:999px;background-color:${accent};color:#FFFFFF !important;font-weight:700;font-size:14px;line-height:1.2;text-decoration:none;box-shadow:0 8px 18px -6px rgba(255,107,82,0.5);" ${attrs}>${label}</a></p>`;
        },
    );
    return withButtons
        .replace(/<p(?![^>]*\bstyle=)(\s|>)/gi, `<p style="margin:0 0 14px 0;line-height:1.65;color:${textColor};"$1`)
        .replace(/<h2(?![^>]*\bstyle=)(\s|>)/gi, `<h2 style="margin:20px 0 10px 0;font-size:20px;font-weight:800;color:${primary};line-height:1.25;letter-spacing:-0.3px;"$1`)
        .replace(/<h3(?![^>]*\bstyle=)(\s|>)/gi, `<h3 style="margin:16px 0 8px 0;font-size:16px;font-weight:800;color:${primary};line-height:1.35;"$1`)
        .replace(/<ul(?![^>]*\bstyle=)(\s|>)/gi, `<ul style="margin:0 0 14px 0;padding-left:22px;color:${textColor};"$1`)
        .replace(/<ol(?![^>]*\bstyle=)(\s|>)/gi, `<ol style="margin:0 0 14px 0;padding-left:22px;color:${textColor};"$1`)
        .replace(/<li(?![^>]*\bstyle=)(\s|>)/gi, `<li style="margin:0 0 6px 0;line-height:1.55;"$1`)
        .replace(/<a(?![^>]*\bstyle=)(\s)/gi, `<a style="color:${accent};font-weight:600;text-decoration:underline;"$1`)
        .replace(/<blockquote(?![^>]*\bstyle=)(\s|>)/gi, `<blockquote style="margin:16px 0;padding:14px 18px;border-left:4px solid ${accent};background-color:#FFF6F3;border-radius:12px;color:${primary};"$1`)
        .replace(/<table(?![^>]*\bstyle=)(\s|>)/gi, `<table style="width:100%;border-collapse:collapse;margin:14px 0;"$1`)
        .replace(/<th(?![^>]*\bstyle=)(\s|>)/gi, `<th style="border:1px solid #CBD5E1;padding:8px 10px;background-color:#F1F5F9;text-align:left;font-size:13px;"$1`)
        .replace(/<td(?![^>]*\bstyle=)(\s|>)/gi, `<td style="border:1px solid #CBD5E1;padding:8px 10px;font-size:13px;"$1`);
}

export function extractTemplateVariables(
    subject: string,
    bodyHtml: string,
    existing: TemplateVariableDef[] = [],
    builtIn: TemplateVariableDef[] = [],
): TemplateVariableDef[] {
    const combined = `${subject}\n${bodyHtml}`;
    const matches = Array.from(combined.matchAll(/\{\{([a-z0-9_]+)\}\}/g)).map((m) => m[1]);
    const uniqueKeys = Array.from(new Set(matches));

    const existingMap = new Map(existing.map((e) => [e.key, e]));
    const builtInMap = new Map(builtIn.map((b) => [b.key, b]));

    return uniqueKeys.map((key) => {
        const ex = existingMap.get(key);
        const bi = builtInMap.get(key);
        return {
            key,
            label: ex?.label || bi?.label || key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()),
            source: bi ? 'student' : 'custom',
            required: ex?.required ?? bi?.required ?? true,
            default_value: ex?.default_value,
        };
    });
}

export function renderClientEmailHtml(
    subject: string,
    bodyHtml: string,
    values: Record<string, string>,
    visual: CommunicationVisualSetting,
): { subject: string; innerHtml: string; fullHtml: string; missingKeys: string[] } {
    const replacePlain = (txt: string) =>
        txt.replace(/\{\{([a-z0-9_]+)\}\}/g, (match, k: string) => {
            const val = (values[k] ?? '').trim();
            return val !== '' ? val : match;
        });

    const replaceHtml = (html: string) =>
        html.replace(/\{\{([a-z0-9_]+)\}\}/g, (match, k: string) => {
            const val = (values[k] ?? '').trim();
            return val !== '' ? escapeHtml(val) : match;
        });

    const renderedSubject = replacePlain(subject);
    const renderedBody = replaceHtml(bodyHtml || '');
    const renderedSignature = replaceHtml(visual.signature_html || '');
    const renderedFooter = replaceHtml(visual.footer_html || '');

    const leftover = Array.from(
        `${renderedSubject}\n${renderedBody}`.matchAll(/\{\{([a-z0-9_]+)\}\}/g),
    ).map((m) => m[1]);
    const missingKeys = Array.from(new Set(leftover));

    const primary = visual.primary_color || '#101E33';
    const accent = visual.accent_color || '#FF6B52';
    const bg = visual.background_color || '#F4F6FA';
    const surface = visual.surface_color || '#FFFFFF';
    const text = visual.text_color || '#1E293B';
    const font = visual.font_family || "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif";

    const logoUrl = toAbsoluteClientUrl(visual.logo_url);
    const bannerUrl = toAbsoluteClientUrl(visual.banner_image_url);

    const styledBody = applyEmailInlineStylesClient(renderedBody, primary, accent, text);
    const styledSignature = applyEmailInlineStylesClient(renderedSignature, primary, accent, text);
    const styledFooter = applyEmailInlineStylesClient(renderedFooter, '#FFFFFF', accent, '#CBD5E1');

    const accentBarHtml = visual.show_accent_bar
        ? `<tr><td style="height:5px;background-color:${accent};background-image:linear-gradient(90deg, ${accent} 0%, #FF8E75 55%, #CFE4FF 100%);font-size:0;line-height:0;">&nbsp;</td></tr>`
        : '';

    const badgeHtml =
        visual.show_header_badge && (visual.header_badge_text || '').trim() !== ''
            ? `<div style="margin-top:10px;"><span style="display:inline-block;padding:4px 14px;border-radius:999px;background-color:${accent};color:#FFFFFF;font-size:11px;font-weight:700;letter-spacing:0.4px;text-transform:uppercase;">${escapeHtml(visual.header_badge_text || '')}</span></div>`
            : '';

    const logoHtml = logoUrl
        ? `<img src="${escapeHtml(logoUrl)}" alt="${escapeHtml(visual.header_title || 'Sapius')}" style="max-height:42px;width:auto;display:inline-block;border:0;outline:none;text-decoration:none;" />`
        : `<span style="font-size:22px;font-weight:800;color:#FFFFFF;letter-spacing:-0.5px;">${escapeHtml(visual.header_title || 'SAPIUS')}</span>`;

    const subtitleHtml = (visual.header_subtitle || '').trim() !== ''
        ? `<p style="margin:6px 0 0 0;font-size:13px;color:#CFE4FF;line-height:1.4;">${escapeHtml(visual.header_subtitle || '')}</p>`
        : '';

    const bannerHtml = bannerUrl
        ? `<tr><td style="padding:0;"><img src="${escapeHtml(bannerUrl)}" alt="Banner" style="width:100%;max-width:600px;height:auto;display:block;border:0;" /></td></tr>`
        : '';

    const signatureBlock = styledSignature
        ? `<div style="margin-top:24px;padding-top:18px;border-top:1px solid #E2E8F0;font-size:14px;line-height:1.6;color:${text};">${styledSignature}</div>`
        : '';

    const footerBlock = styledFooter
        ? `<tr><td style="padding:22px 28px;background-color:${primary};background-image:linear-gradient(180deg, ${primary} 0%, #0B1524 100%);text-align:center;font-size:12px;line-height:1.55;color:#CBD5E1;"><div style="color:${accent};font-family:monospace;font-size:12px;letter-spacing:6px;font-weight:700;margin-bottom:8px;">+ + + +</div><div style="font-size:12px;font-weight:700;color:#FFFFFF;margin-bottom:6px;">“Tu formación, nuestra pasión”</div>${styledFooter}</td></tr>`
        : '';

    const plusGrid = `<div style="color:${accent};opacity:0.65;font-family:monospace;font-size:11px;line-height:1.25;letter-spacing:5px;font-weight:700;">+ + +<br>+ + +</div>`;

    const fullHtml = `<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>${escapeHtml(renderedSubject)}</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
@media only screen and (max-width: 620px) {
    .sapius-container { width: 100% !important; }
    .sapius-pad { padding: 20px 18px !important; }
    .sapius-plus-col { display: none !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background-color:${bg};font-family:${font};color:${text};-webkit-font-smoothing:antialiased;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:${bg};background-image:linear-gradient(135deg, #E6F0FF 0%, ${bg} 50%, #FFEAE2 100%);width:100%;">
    <tr>
        <td align="center" style="padding:28px 12px;">
            <table role="presentation" class="sapius-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background-color:${surface};border-radius:20px;overflow:hidden;border:1px solid #FFD4C8;box-shadow:0 14px 34px -14px rgba(16,30,51,0.14);">
                ${accentBarHtml}
                <tr>
                    <td class="sapius-pad" style="padding:24px 28px;background-color:${primary};background-image:linear-gradient(135deg, ${primary} 0%, #192B47 100%);text-align:center;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td class="sapius-plus-col" width="64" align="left" valign="middle">${plusGrid}</td>
                                <td align="center" valign="middle">
                                    ${logoHtml}
                                    ${subtitleHtml}
                                    ${badgeHtml}
                                </td>
                                <td class="sapius-plus-col" width="64" align="right" valign="middle">${plusGrid}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                ${bannerHtml}
                <tr>
                    <td style="height:6px;background-color:#FFF4F0;background-image:linear-gradient(90deg, #CFE4FF 0%, #FFF7F4 50%, #FFD9CE 100%);font-size:0;line-height:0;">&nbsp;</td>
                </tr>
                <tr>
                    <td class="sapius-pad" style="padding:28px;font-size:15px;line-height:1.65;color:${text};">
                        ${styledBody}
                        ${signatureBlock}
                    </td>
                </tr>
                ${footerBlock}
            </table>
        </td>
    </tr>
</table>
</body>
</html>`;

    return {
        subject: renderedSubject,
        innerHtml: styledBody,
        fullHtml,
        missingKeys,
    };
}
