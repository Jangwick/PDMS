<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:12px;">
        <tr>
            <td style="padding:28px 32px;">
                <p style="margin:0 0 4px;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#183664;font-weight:bold;">Archon Nell</p>
                <h1 style="margin:0 0 16px;font-size:20px;color:#0f172a;">Your email change code</h1>
                <p style="margin:0 0 20px;font-size:14px;line-height:22px;">Someone asked to change the sign-in email address of a Performance &amp; Development Management account to this address. Enter this code to confirm the change.</p>
                <p style="margin:0 0 20px;padding:14px 0;text-align:center;font-size:32px;letter-spacing:8px;font-weight:bold;color:#183664;background:#f1f5f9;border-radius:8px;">{{ $code }}</p>
                <p style="margin:0 0 8px;font-size:13px;line-height:20px;color:#475569;">The code works once and expires in {{ $minutes }} minutes.</p>
                <p style="margin:0;font-size:13px;line-height:20px;color:#475569;">If you did not ask for this change, ignore this email: nothing changes without the code.</p>
            </td>
        </tr>
    </table>
</body>
</html>
