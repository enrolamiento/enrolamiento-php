#!/usr/bin/env python3
"""Genera tests/fixtures/utf8-corpus.json: el corpus diferencial de Utf8::reparar.

El esperado de cada caso lo da un oráculo independiente del SDK: bytes.decode('utf-8', 'replace') de CPython, que
cambia cada subparte maximal inválida por un U+FFFD (Unicode, capítulo 3, «U+FFFD Substitution of Maximal
Subparts»). Es determinista: la semilla es fija y solo usa random.Random, cuyas secuencias no cambian entre versiones
de Python 3.

    python3 -I tools/utf8-corpus.py            # escribe el fixture
    python3 -I tools/utf8-corpus.py --check    # sale con 1 si el fixture commiteado no es el que genera

Provisorio: cuando sdk-conformance publique vectors/utf8-corpus.json (el corpus común de todos los SDK), ese reemplaza a
este fixture.
"""

import json
import pathlib
import random
import sys

SEMILLA = 20261209
CASOS_DE_BYTES = 3000
CASOS_DE_JSON = 2000
SALIDA = pathlib.Path(__file__).resolve().parent.parent / 'tests' / 'fixtures' / 'utf8-corpus.json'

# Los bordes de la tabla 3-7 de Unicode y algunos ASCII: la mitad de los bytes aleatorios sale de aquí.
INTERESANTES = [
    0x00, 0x22, 0x41, 0x5C, 0x7F, 0x80, 0x8F, 0x90, 0x9F, 0xA0, 0xBB, 0xBF, 0xC0, 0xC1, 0xC2, 0xDF, 0xE0, 0xE1,
    0xEC, 0xED, 0xEE, 0xEF, 0xF0, 0xF1, 0xF3, 0xF4, 0xF5, 0xFF,
]

# JSON válido en UTF-8 donde se inyectan secuencias.
PLANTILLAS = [
    '{"Comentario":"Peñalolén","Total":3}',
    '{"Message":"Ocurrió un error."}',
    '["a","€",1,true,null]',
    '"texto con 😀 y ñ"',
    '{"Detalle":{"Aprobadas":[1,2],"Nota":"señal €"}}',
    '{"clave":"valor"}',
]

INYECCIONES = [
    b'\x80', b'\xbf', b'\xc0\xaf', b'\xc1\xbf', b'\xc2', b'\xc2\x41', b'\xe0\x80\x80', b'\xe0\xa0', b'\xe2\x82',
    b'\xed\xa0\x80', b'\xf0\x8f\xbf\xbf', b'\xf0\x9f\x98', b'\xf4\x90\x80\x80', b'\xf5', b'\xff', b'\xef\xbb',
    b'\x80\x80', b'\xe9', b'\xf1',
]


def byte_aleatorio(rng):
    return rng.choice(INTERESANTES) if rng.random() < 0.5 else rng.randrange(256)


def casos():
    rng = random.Random(SEMILLA)
    for _ in range(CASOS_DE_BYTES):
        yield bytes(byte_aleatorio(rng) for _ in range(rng.randint(1, 16)))
    for _ in range(CASOS_DE_JSON):
        entrada = bytearray(rng.choice(PLANTILLAS).encode('utf-8'))
        for _ in range(rng.randint(1, 3)):
            if rng.random() < 0.75:
                inyeccion = rng.choice(INYECCIONES)
            else:
                inyeccion = bytes(byte_aleatorio(rng) for _ in range(rng.randint(1, 4)))
            posicion = rng.randint(0, len(entrada))
            entrada[posicion:posicion] = inyeccion
        yield bytes(entrada)


def generar():
    lineas = [
        '{',
        '  "version": 1,',
        '  "semilla": %d,' % SEMILLA,
        '  "oraculo": "bytes.decode(\'utf-8\', \'replace\') de CPython; el esperado va en UTF-8",',
        '  "casos": [',
    ]
    todos = list(casos())
    for i, entrada in enumerate(todos):
        esperado = entrada.decode('utf-8', 'replace').encode('utf-8')
        caso = json.dumps({'entrada': entrada.hex(), 'esperado': esperado.hex()})
        lineas.append('    ' + caso + (',' if i < len(todos) - 1 else ''))
    lineas += ['  ]', '}', '']
    return '\n'.join(lineas)


def main():
    texto = generar()
    if sys.argv[1:] == ['--check']:
        if SALIDA.read_text(encoding='utf-8') != texto:
            print('tests/fixtures/utf8-corpus.json no es el que genera tools/utf8-corpus.py.', file=sys.stderr)
            return 1
        return 0
    if sys.argv[1:]:
        print('Uso: python3 -I tools/utf8-corpus.py [--check]', file=sys.stderr)
        return 2
    SALIDA.parent.mkdir(parents=True, exist_ok=True)
    SALIDA.write_text(texto, encoding='utf-8', newline='\n')
    return 0


if __name__ == '__main__':
    sys.exit(main())
