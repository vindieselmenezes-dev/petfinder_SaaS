<?php

declare(strict_types=1);

/**
 * ==========================================================
 * ECOSISTEMPET
 * Helper: PixBrCode
 * Monta o "PIX copia e cola" (BR Code estático com valor) e o
 * texto que vai dentro do QR code. Não chama nenhum serviço.
 * ==========================================================
 */

class PixBrCode
{
    /**
     * Tira a máscara que costuma vir ao digitar a chave: CPF/CNPJ vira só números e celular com máscara
     * vira +55DDDNÚMERO. E-mail, chave aleatória e números sem máscara ficam como estão.
     */
    public static function normalizarChave(string $chave): string
    {
        $c = trim($chave);

        if (preg_match('/^\d{3}\.\d{3}\.\d{3}-\d{2}$/', $c) || preg_match('/^\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}$/', $c)) {
            return (string) preg_replace('/\D/', '', $c);
        }

        // Celular/telefone com máscara (só mexe se houver parênteses, espaço ou traço; número puro pode ser CPF)
        if (preg_match('/^(\+?55)?\s*\(?\d{2}\)?\s*9?\d{4}[-\s]?\d{4}$/', $c) && preg_match('/[()\s-]/', $c)) {
            $d = (string) preg_replace('/\D/', '', $c);
            if (strlen($d) < 12 || !str_starts_with($d, '55')) {
                $d = '55' . $d;
            }

            return '+' . $d;
        }

        return $c;
    }

    /** Identificador do PIX: só letras e números, 1 a 25 caracteres. */
    public static function limparTxid(string $txid): string
    {
        $limpo = preg_replace('/[^A-Za-z0-9]/', '', $txid) ?? '';

        return $limpo === '' ? '***' : substr($limpo, 0, 25);
    }

    /** Nome/cidade: sem acento, maiúsculo, só caracteres seguros, com limite de tamanho. */
    public static function limparTexto(string $texto, int $max): string
    {
        // Tabela própria (e não iconv) para dar o mesmo resultado no Windows/XAMPP e na hospedagem.
        $t = strtr(trim($texto), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N',
        ]);
        $t = strtoupper((string) preg_replace('/[^A-Za-z0-9 ]/', '', $t));
        $t = trim((string) preg_replace('/\s+/', ' ', $t));

        return substr($t, 0, $max);
    }

    public static function gerar(string $chave, string $beneficiario, string $cidade, float $valor, string $txid): string
    {
        $chave = self::normalizarChave($chave); // protege também chaves já salvas com máscara
        $nome = self::limparTexto($beneficiario, 25);
        $cid = self::limparTexto($cidade, 15);

        if ($chave === '' || strlen($chave) > 77 || $nome === '' || $cid === '' || $valor <= 0) {
            throw new InvalidArgumentException('Dados do PIX incompletos ou inválidos.');
        }

        $conta = self::campo('00', 'br.gov.bcb.pix') . self::campo('01', $chave);

        $payload = self::campo('00', '01')                                     // versão do BR Code
            . self::campo('01', '11')                                           // 11 = pode ser reutilizado
            . self::campo('26', $conta)                                         // conta do recebedor (PIX)
            . self::campo('52', '0000')                                         // categoria (não informada)
            . self::campo('53', '986')                                          // moeda: real
            . self::campo('54', number_format($valor, 2, '.', ''))              // valor
            . self::campo('58', 'BR')
            . self::campo('59', $nome)
            . self::campo('60', $cid)
            . self::campo('62', self::campo('05', self::limparTxid($txid)))     // identificador (txid)
            . '6304';

        return $payload . self::crc16($payload);
    }

    /** CRC16/CCITT-FALSE (polinômio 0x1021, início 0xFFFF), em hexadecimal maiúsculo de 4 dígitos. */
    public static function crc16(string $dados): string
    {
        $crc = 0xFFFF;
        $tam = strlen($dados);
        for ($i = 0; $i < $tam; $i++) {
            $crc ^= ord($dados[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    private static function campo(string $id, string $valor): string
    {
        return $id . str_pad((string) strlen($valor), 2, '0', STR_PAD_LEFT) . $valor;
    }
}
