<?php

namespace App\Domains\AgentRuntime\Services;

use App\Domains\Integrations\Models\AgentTool;

/**
 * Prepares inputs for a client's website (MCP) tool, keeping the customer's WhatsApp identity pinned.
 */
class McpToolRunner
{
    /** Inputs that identify the customer. Their value always comes from WhatsApp, never from the model. */
    private const PHONE_ARGUMENT = '/^(customer|contact|user|client|patient|guest)?_?(phone|mobile|whatsapp|wa_?id|msisdn)(_?(number|no))?$/i';

    /**
     * Keep only the inputs the tool declares and put the customer's own number into identity inputs.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{arguments: array<string, mixed>, missing: array<int, string>}
     */
    public function prepareArguments(AgentTool $tool, array $arguments, string $contactPhone): array
    {
        $declared = $tool->argumentNames();

        if ($declared !== []) {
            $arguments = array_intersect_key($arguments, array_flip($declared));
        }

        foreach ($declared as $name) {
            if (preg_match(self::PHONE_ARGUMENT, $name) === 1) {
                $arguments[$name] = $contactPhone;
            }
        }

        $required = array_filter((array) ($tool->input_schema['required'] ?? []), 'is_string');
        $missing = array_values(array_filter(
            $required,
            fn (string $name): bool => ! array_key_exists($name, $arguments) || $arguments[$name] === '' || $arguments[$name] === null,
        ));

        return ['arguments' => $arguments, 'missing' => $missing];
    }
}
