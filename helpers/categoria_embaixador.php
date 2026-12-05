<?php

function obterCategoriaEmbaixador(?string $dataNascimento, string $dataReferencia): string
{
    if ($dataNascimento === null || $dataNascimento === '') {
        return 'Fora de idade';
    }

    $nascimento = DateTimeImmutable::createFromFormat('!Y-m-d', $dataNascimento);
    $referencia = DateTimeImmutable::createFromFormat('!Y-m-d', $dataReferencia);

    if (
        !$nascimento
        || !$referencia
        || $nascimento->format('Y-m-d') !== $dataNascimento
        || $referencia->format('Y-m-d') !== $dataReferencia
        || $nascimento > $referencia
    ) {
        return 'Fora de idade';
    }

    $idade = $nascimento->diff($referencia)->y;

    if ($idade >= 9 && $idade < 12) {
        return 'Júnior';
    }

    if ($idade >= 12 && $idade < 15) {
        return 'Adolescente';
    }

    if ($idade >= 15 && $idade < 18) {
        return 'Juvenil';
    }

    return 'Fora de idade';
}
