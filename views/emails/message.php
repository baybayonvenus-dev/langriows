<?php /** @var string $heading @var string $intro @var ?string $code @var ?array $button @var string $note */ ?>
<div style="margin:0;padding:32px 16px;background:#eef5fd;font-family:'Segoe UI',Roboto,Arial,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:20px;border:1px solid #e2e8f0;">
    <tr>
      <td style="padding:32px 32px 0;">
        <div style="font-size:22px;font-weight:800;letter-spacing:-0.5px;color:#1459d9;">Sakay<span style="color:#0b2554;">Caluya</span></div>
      </td>
    </tr>
    <tr>
      <td style="padding:24px 32px 8px;">
        <h1 style="margin:0 0 8px;font-size:22px;line-height:1.3;color:#0f172a;"><?= e($heading) ?></h1>
        <p style="margin:0;font-size:15px;line-height:1.6;color:#334155;"><?= e($intro) ?></p>
      </td>
    </tr>
    <?php if ($code): ?>
    <tr>
      <td style="padding:24px 32px;">
        <div style="background:#e8f0fd;border-radius:16px;padding:20px;text-align:center;font-size:36px;font-weight:800;letter-spacing:12px;color:#0b2554;font-family:Consolas,'Courier New',monospace;"><?= e($code) ?></div>
      </td>
    </tr>
    <?php endif ?>
    <?php if ($button): ?>
    <tr>
      <td style="padding:24px 32px;">
        <a href="<?= e($button[1]) ?>" style="display:block;background:#1459d9;color:#ffffff;text-decoration:none;text-align:center;font-weight:700;font-size:16px;padding:14px 20px;border-radius:12px;"><?= e($button[0]) ?></a>
      </td>
    </tr>
    <?php endif ?>
    <tr>
      <td style="padding:0 32px 32px;">
        <p style="margin:0;font-size:13px;line-height:1.6;color:#64748b;"><?= e($note) ?></p>
      </td>
    </tr>
  </table>
  <p style="max-width:480px;margin:16px auto 0;text-align:center;font-size:12px;color:#64748b;">SakayCaluya · Boat trips from Caluya, Antique</p>
</div>
