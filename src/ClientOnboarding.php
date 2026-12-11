<?php
declare(strict_types=1);
function client_password_valid(string $password):bool {
 return preg_match('//u',$password)===1 && mb_strlen($password)>=8 && strlen($password)<=72 && preg_match('/\p{Lu}/u',$password)===1 && preg_match('/[0-9]/',$password)===1 && preg_match('/[^\p{L}\p{N}\s\p{C}]/u',$password)===1 && !preg_match('/[\p{C}]/u',$password);
}
function client_password_generate():string {
 return 'A7!'.bin2hex(random_bytes(15));
}
function client_password_rule():string {
 return 'Mínimo 8 caracteres, una mayúscula, un número y un carácter especial. Máximo 72 bytes.';
}
function client_welcome_message(string $brand,string $email,string $password,string $base):array {
 $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 $name=$e($brand);$address=$e($email);$secret=$e($password);$url=$e($base);
 $subject='Tu acceso a Eveliax Creative Studio';
 $plain="Bienvenido/a a Eveliax Creative Studio\n\nTu espacio para $brand está listo.\nAcceso: $base\nUsuario: $email\nContraseña temporal: $password\n\nAl entrar por primera vez deberás elegir una nueva contraseña. La temporal caduca en 48 horas. No compartas estas credenciales. Si caduca, usa la recuperación de contraseña o contacta con tu administradora.\n\nCompleta tu marca, conecta tus redes y empieza a crear contenido.\nEveliax Creative Studio";
 $html='<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#f8f6f1;color:#26221e;font-family:Arial,sans-serif"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#fff;border:1px solid #e6dfd3;border-radius:16px"><tr><td align="center" style="padding:32px 24px;background:#29241e;color:#fff;border-radius:16px 16px 0 0"><div style="font-size:28px;letter-spacing:3px;color:#d6b97e;font-family:Georgia,serif">EVELIAX</div><div style="font-size:12px;letter-spacing:3px;margin-top:8px">CREATIVE STUDIO</div></td></tr><tr><td style="padding:30px 26px"><p style="font-size:12px;color:#79571f;font-weight:bold;letter-spacing:1px">TU ESPACIO YA ESTÁ LISTO</p><h1 style="font-family:Georgia,serif;font-size:28px;line-height:1.2;margin:12px 0">Bienvenido/a a tu estudio creativo</h1><p style="font-size:16px;line-height:1.6">Hemos creado el espacio de <strong>'.$name.'</strong>. Desde ahora puedes gestionar tu marca, crear campañas, preparar publicaciones y organizar tus redes desde un único lugar.</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8f6f1;border:1px solid #e6dfd3;border-radius:10px"><tr><td style="padding:18px;line-height:1.6;overflow-wrap:anywhere"><div style="font-size:12px;color:#655d52">USUARIO</div><strong>'.$address.'</strong><div style="margin-top:14px;font-size:12px;color:#655d52">CONTRASEÑA TEMPORAL</div><strong style="font-family:monospace;font-size:16px">'.$secret.'</strong></td></tr></table><p style="text-align:center;margin:26px 0"><a href="'.$url.'" style="display:inline-block;background:#79571f;color:#fff;text-decoration:none;padding:15px 26px;border-radius:8px;font-weight:bold">Acceder a mi estudio</a></p><p style="font-size:14px;line-height:1.6"><strong>Tu primer acceso:</strong> deberás sustituir la contraseña temporal por una propia. Caduca en 48 horas. No compartas las credenciales; si caducan, usa la recuperación de contraseña.</p><hr style="border:0;border-top:1px solid #e6dfd3;margin:24px 0"><h2 style="font-size:17px">Empieza en tres pasos</h2><p style="font-size:14px;line-height:1.8">1. Completa los datos de tu marca.<br>2. Configura tus redes y preferencias creativas.<br>3. Crea tu primera campaña o publicación.</p><p style="font-size:12px;color:#655d52;overflow-wrap:anywhere">Acceso directo: '.$url.'</p></td></tr><tr><td style="background:#f0e5cf;padding:18px 26px;font-size:12px;color:#533b16;line-height:1.5;border-radius:0 0 16px 16px">Eveliax Creative Studio · Tu marca, tu espacio creativo.<br>Si no esperabas este correo, contacta con la administración.</td></tr></table></td></tr></table></body></html>';
 return compact('subject','plain','html');
}
function client_welcome_send(array $cfg,string $brand,string $email,string $password,?callable $transport=null):bool {
 $from=($cfg['welcome_mail_from']??'')?:($cfg['password_reset_from']??'');
 $base=rtrim((string)($cfg['public_url']??''),'/');
 if(!is_string($from)||!filter_var($from,FILTER_VALIDATE_EMAIL)||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?(?:/[a-zA-Z0-9_/-]*)?$~D',$base))return false;
 $m=client_welcome_message($brand,$email,$password,$base);
 $boundary='studio_'.bin2hex(random_bytes(18));
 $headers=['From'=>'Eveliax Studio <'.$from.'>','MIME-Version'=>'1.0','Content-Type'=>'multipart/alternative; boundary="'.$boundary.'"'];
 $body='--'.$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($m['plain'])).'--'.$boundary."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($m['html'])).'--'.$boundary."--\r\n";
 try{return (bool)($transport??static fn($to,$subject,$message,$header)=>@mail($to,$subject,$message,$header))($email,$m['subject'],$body,$headers);}catch(Throwable){return false;}
}
