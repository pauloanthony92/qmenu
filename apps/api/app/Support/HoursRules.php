<?php

namespace App\Support;

use Illuminate\Validation\Validator;

/** Validação do horário (assistente e página Horário): até 2 períodos por dia. */
class HoursRules
{
    public static function rules(): array
    {
        return [
            'hours' => ['required', 'array', 'max:14'],
            'hours.*.weekday' => ['required', 'integer', 'between:0,6'],
            'hours.*.opens' => ['required', 'date_format:H:i'],
            'hours.*.closes' => ['required', 'date_format:H:i', 'different:hours.*.opens'],
        ];
    }

    public static function messages(): array
    {
        return [
            'hours.required' => 'Indique pelo menos um período de abertura.',
            'hours.*.opens.date_format' => 'Use horas no formato 09:30.',
            'hours.*.closes.date_format' => 'Use horas no formato 23:00.',
            'hours.*.closes.different' => 'A hora de fecho tem de ser diferente da de abertura.',
        ];
    }

    /** Regra que as regras simples não cobrem: no máximo 2 períodos no mesmo dia. */
    public static function after(Validator $validator): void
    {
        $perDay = collect($validator->getData()['hours'] ?? [])->countBy(fn ($p) => $p['weekday'] ?? null);
        if ($perDay->contains(fn ($n) => $n > 2)) {
            $validator->errors()->add('hours', 'No máximo 2 períodos por dia (por exemplo, almoço e jantar).');
        }
    }
}
