<?php

// Filtro básico de apodos (contrato sesion.md, sección 14). Entradas en minúsculas y sin tildes.
// Se comparan por palabra entera, nunca por fragmento. Cambiarlas exige editar este archivo y publicar.
return [
    'entradas' => [
        // Español rioplatense
        'puto', 'puta', 'hijoputa', 'mierda', 'pelotudo', 'culiado',
        'maricon', 'trolo', 'sudaca', 'negrata', 'retardado', 'subnormal',
        // Inglés
        'fuck', 'fucker', 'motherfucker', 'shit', 'bitch', 'cunt',
        'nigga', 'whore', 'slut', 'retard', 'tranny',
        // Ambos
        'nazi',
    ],

    // Se comparan sin reducir letras repetidas (reducidas coincidirían con "niger" y "fagot").
    'sin_reducir' => ['nigger', 'faggot'],
];
