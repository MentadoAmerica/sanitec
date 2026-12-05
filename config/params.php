<?php

return [
    'adminEmail' => 'admin@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'Example.com mailer',
    // minutos adicionales tras el fin del horario para terminar una verificación ya iniciada
    'toleranciaRondaMinutos' => 15,
    // URL pública base del sistema (esquema, dominio y ruta de la aplicación, sin barra final) usada en los códigos QR;
    // se configura con SANITEC_PUBLIC_BASE_URL. Sin ella, solo en desarrollo se usa el host de la petición.
    'urlBasePublica' => getenv('SANITEC_PUBLIC_BASE_URL') ?: null,
];
