<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Certificado Oficial — Sapius</title>
    <style>
        @page {
            size: letter landscape;
            margin: 8mm 10mm;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'DejaVu Sans', 'Helvetica', 'Arial', sans-serif;
            color: #101E33;
            background-color: #FCFBF8;
        }
        .sheet {
            position: relative;
            width: 100%;
            background-color: #FCFBF8;
            page-break-inside: avoid;
        }
        .navy-frame {
            position: relative;
            width: 100%;
            border: 3mm solid #101E33;
            padding: 2mm;
            background-color: #FFFFFF;
        }
        .gold-frame-outer {
            position: relative;
            width: 100%;
            border: 1.5pt solid #C5A059;
            padding: 1.2mm;
            background-color: #FFFFFF;
        }
        .gold-frame-inner {
            position: relative;
            width: 100%;
            border: 0.75pt solid #DFC58B;
            padding: 7mm 12mm 5mm 12mm;
            background-color: #FFFFFF;
            overflow: hidden;
        }
        .corner-accent-tl {
            position: absolute;
            top: 0;
            left: 0;
            width: 16mm;
            height: 2.5pt;
            background-color: #FF6B52;
        }
        .corner-accent-br {
            position: absolute;
            bottom: 0;
            right: 0;
            width: 16mm;
            height: 2.5pt;
            background-color: #FF6B52;
        }
        .watermark {
            position: absolute;
            right: 16mm;
            top: 34mm;
            width: 96mm;
            opacity: 0.045;
            z-index: 0;
        }
        .preview-ribbon {
            position: absolute;
            top: 5mm;
            right: 7mm;
            padding: 2.5pt 8pt;
            border: 0.75pt solid #FF6B52;
            background-color: #FFF4F1;
            color: #D94832;
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: 1.2pt;
            text-transform: uppercase;
            z-index: 3;
        }
        .content {
            position: relative;
            z-index: 2;
            text-align: center;
        }
        .header-logo-wrap {
            height: 13mm;
            margin-bottom: 2mm;
        }
        .header-logo {
            height: 11.5mm;
            width: auto;
        }
        .logo-fallback {
            font-size: 24pt;
            font-weight: bold;
            color: #101E33;
            letter-spacing: -0.5pt;
        }
        .logo-fallback span {
            color: #FF6B52;
        }
        .institution-kicker {
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 2.8pt;
            color: #64748B;
            text-transform: uppercase;
            margin: 0 0 3.5mm 0;
        }
        .ornament-table {
            width: 58mm;
            margin: 0 auto 4.5mm auto;
            border-collapse: collapse;
        }
        .ornament-line {
            border-top: 1pt solid #C5A059;
            width: 24mm;
            height: 1px;
        }
        .ornament-dot {
            width: 6pt;
            height: 6pt;
            background-color: #FF6B52;
            border-radius: 50%;
            margin: 0 auto;
        }
        .doc-title {
            font-family: 'DejaVu Serif', 'Times New Roman', serif;
            font-size: 24pt;
            font-weight: bold;
            color: #101E33;
            letter-spacing: 1.6pt;
            text-transform: uppercase;
            margin: 0 0 3.5mm 0;
        }
        .grant-text {
            font-size: 11pt;
            color: #475569;
            margin: 0 0 4.5mm 0;
        }
        .student-name {
            font-family: 'DejaVu Serif', 'Times New Roman', serif;
            font-size: 25pt;
            font-weight: bold;
            color: #101E33;
            width: 78%;
            margin: 0 auto 5mm auto;
            padding: 0 4mm 2.5mm 4mm;
            border-bottom: 1.5pt solid #C5A059;
            line-height: 1.15;
        }
        .accreditation-text {
            font-size: 10.5pt;
            color: #475569;
            margin: 0 0 2.5mm 0;
        }
        .course-name {
            font-size: 16.5pt;
            font-weight: bold;
            color: #101E33;
            width: 86%;
            margin: 0 auto 3.5mm auto;
            line-height: 1.25;
            min-height: 12mm;
        }
        .meta-line {
            font-size: 9.5pt;
            color: #64748B;
            margin: 0 0 6mm 0;
        }
        .meta-line strong {
            color: #101E33;
        }
        .signatures-table {
            width: 92%;
            margin: 2mm auto 4.5mm auto;
            border-collapse: collapse;
        }
        .signatures-table td {
            vertical-align: middle;
            text-align: center;
        }
        .sig-col {
            width: 37%;
            padding: 6mm 6mm 0 6mm;
        }
        .seal-col {
            width: 26%;
            padding: 0;
        }
        .sig-line {
            border-top: 1pt solid #101E33;
            width: 82%;
            margin: 0 auto 2mm auto;
        }
        .sig-name {
            font-size: 10.5pt;
            font-weight: bold;
            color: #101E33;
            margin: 0;
        }
        .sig-role {
            font-size: 8.5pt;
            color: #64748B;
            margin: 1pt 0 0 0;
        }
        .seal-outer {
            width: 25mm;
            height: 25mm;
            border-radius: 50%;
            border: 1.8pt solid #C5A059;
            background-color: #101E33;
            margin: 0 auto;
            padding: 2.2mm;
        }
        .seal-inner {
            width: 100%;
            height: 19.2mm;
            border-radius: 50%;
            border: 0.75pt dashed #DFC58B;
            text-align: center;
            padding-top: 3.2mm;
        }
        .seal-icon {
            height: 7.5mm;
            width: auto;
            margin-bottom: 1mm;
        }
        .seal-text {
            font-size: 5.5pt;
            font-weight: bold;
            letter-spacing: 0.8pt;
            color: #FCFBF8;
            text-transform: uppercase;
            line-height: 1.15;
        }
        .footer-bar {
            width: 100%;
            border-top: 0.75pt solid #E2E8F0;
            padding-top: 2.5mm;
            font-size: 8pt;
            color: #64748B;
            text-align: center;
        }
        .folio-code {
            font-family: 'DejaVu Sans Mono', 'Courier New', monospace;
            font-weight: bold;
            color: #101E33;
            letter-spacing: 0.8pt;
            font-size: 8.5pt;
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="navy-frame">
            <div class="gold-frame-outer">
                <div class="gold-frame-inner">
                    <div class="corner-accent-tl"></div>
                    <div class="corner-accent-br"></div>

                    @if(!empty($isotype_watermark_base64))
                        <img src="{{ $isotype_watermark_base64 }}" class="watermark" alt="">
                    @endif

                    @if(!empty($is_preview))
                        <div class="preview-ribbon">Vista Previa de Diseño</div>
                    @endif

                    <div class="content">
                        <div class="header-logo-wrap">
                            @if(!empty($logo_dark_base64))
                                <img src="{{ $logo_dark_base64 }}" class="header-logo" alt="Sapius">
                            @else
                                <div class="logo-fallback">sapius<span>.</span></div>
                            @endif
                        </div>

                        <p class="institution-kicker">Instituto de Formación y Excelencia Académica</p>

                        <table class="ornament-table">
                            <tr>
                                <td class="ornament-line"></td>
                                <td style="width: 10mm; text-align: center;"><div class="ornament-dot"></div></td>
                                <td class="ornament-line"></td>
                            </tr>
                        </table>

                        <h1 class="doc-title">Certificado de Finalización</h1>

                        <p class="grant-text">Otorga el presente reconocimiento académico a:</p>

                        <div class="student-name">{{ $student_name }}</div>

                        <p class="accreditation-text">
                            Por haber acreditado satisfactoriamente el programa académico y las evaluaciones correspondientes al curso:
                        </p>

                        <div class="course-name">{{ $course_name }}</div>

                        <p class="meta-line">
                            @if(!empty($cohort_code))
                                Cohorte: <strong>{{ $cohort_code }}</strong> &nbsp;&bull;&nbsp;
                            @endif
                            Expedido el <strong>{{ $issue_date }}</strong>
                        </p>

                        <table class="signatures-table">
                            <tr>
                                <td class="sig-col">
                                    <div class="sig-line"></div>
                                    <p class="sig-name">Dirección Académica</p>
                                    <p class="sig-role">Sapius Capacitación</p>
                                </td>
                                <td class="seal-col">
                                    <div class="seal-outer">
                                        <div class="seal-inner">
                                            @if(!empty($isotype_light_base64))
                                                <img src="{{ $isotype_light_base64 }}" class="seal-icon" alt="s.">
                                            @endif
                                            <div class="seal-text">Excelencia<br>Sapius</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="sig-col">
                                    <div class="sig-line"></div>
                                    <p class="sig-name">{{ $instructor_name ?? 'Titular Académico Sapius' }}</p>
                                    <p class="sig-role">Titular / Instructor del Curso</p>
                                </td>
                            </tr>
                        </table>

                        <div class="footer-bar">
                            Folio de verificación oficial:
                            <span class="folio-code">{{ $validation_code }}</span>
                            &nbsp;|&nbsp;
                            Emitido por Sapius ({{ $verification_url ?? config('app.url') }})
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
