<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

final class EmailService {
    public function sendVerificationCode(string $recipient, string $code): void {
        $required = ['SMTP_HOST','SMTP_USERNAME','SMTP_PASSWORD','MAIL_FROM_ADDRESS'];
        foreach ($required as $key) {
            if (!envv($key)) throw new RuntimeException('Missing SMTP setting: '.$key);
        }
        if (!class_exists(PHPMailer::class)) {
            throw new RuntimeException('PHPMailer is missing. Run composer install on the deployment package.');
        }
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) envv('SMTP_HOST');
        $mail->SMTPAuth = true;
        $mail->Username = (string) envv('SMTP_USERNAME');
        $mail->Password = (string) envv('SMTP_PASSWORD');
        $encryption = strtolower((string) envv('SMTP_ENCRYPTION', 'tls'));
        if ($encryption === 'ssl') $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        else $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) envv('SMTP_PORT', $encryption === 'ssl' ? '465' : '587');
        $mail->CharSet = 'UTF-8';
        $mail->setFrom((string) envv('MAIL_FROM_ADDRESS'), (string) envv('MAIL_FROM_NAME', 'نُون'));
        $mail->addAddress($recipient);
        $mail->isHTML(true);
        $mail->Subject = 'رمز التحقق من البريد الإلكتروني - نُون';
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $mail->Body = '<div dir="rtl" style="font-family:Arial,sans-serif;line-height:1.9;color:#17212b"><h2>مرحباً بك في نُون</h2><p>استخدم رمز التحقق التالي لإكمال إنشاء حسابك:</p><div style="font-size:30px;font-weight:bold;letter-spacing:8px;padding:16px;background:#f3f5f5;border-radius:12px;text-align:center">'.$safeCode.'</div><p>صلاحية الرمز خمس دقائق فقط. لا تشاركه مع أي شخص.</p><p>إذا لم تطلب هذا الرمز، يمكنك تجاهل الرسالة.</p></div>';
        $mail->AltBody = "رمز التحقق من نُون: {$code}\nصلاحية الرمز خمس دقائق. لا تشاركه مع أي شخص.";
        $mail->send();
    }
}
