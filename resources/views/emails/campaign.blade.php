<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $preheader ?? '' }}</title>
    <style type="text/css">
        @media only screen and (max-width: 620px) {
            .statement-col {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                padding-left: 0 !important;
                padding-right: 0 !important;
            }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#f3efe6;font-family:Arial,Helvetica,sans-serif">
    @if(!empty($preheader))
        <div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $preheader }}</div>
    @endif
    @php
        $hasBrandLogo = str_contains($innerHtml, 'alt="Brick Search"');
    @endphp
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#f3efe6">
        <tr>
            <td align="center" style="padding:24px 12px">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="width:100%;max-width:600px;background:#fffcf6;border:1px solid #d5cdb8;border-radius:10px">
                    @unless($hasBrandLogo)
                        <tr>
                            <td style="padding:16px 24px;border-bottom:1px solid #d5cdb8;font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:700;color:#0f6e56">
                                BrickSearch
                            </td>
                        </tr>
                    @endunless
                    <tr>
                        <td style="padding:24px;font-family:Arial,Helvetica,sans-serif">
                            {!! $innerHtml !!}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
