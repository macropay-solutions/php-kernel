<?php

namespace MacropaySolutions\Kernel\Queue;

class SerializesModelsHelper
{
    use SerializesAndRestoresModelIdentifiers;

    public function restorePropertyValue(mixed $value): mixed
    {
        return $this->getRestoredPropertyValue($value);
    }

    public function serializePropertyValue(mixed $value): mixed
    {
        return $this->getSerializedPropertyValue($value);
    }

    public function hashForUniqueId(string $data): string
    {
        $key = $this->getModelIdentifierKeys()[0] ?? null;

        return null === $key ? \hash('sha256', $data) : \hash_hmac('sha256', 'unique-id|' . $data, $key);
    }
}
