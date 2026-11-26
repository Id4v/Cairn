<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A phone number as people type it: digits, spaces, dots, dashes, parentheses and a leading "+",
 * 30 characters at most. Shared by clients and contacts.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class PhoneNumber extends Assert\Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Length(max: 30, maxMessage: 'Le numéro ne doit pas dépasser {{ limit }} caractères.'),
            new Assert\Regex(
                pattern: '/^\+?[0-9 .()\-]+$/',
                message: 'Ce numéro contient des caractères inattendus. Utilise des chiffres, des espaces et éventuellement un « + » au début.',
            ),
        ];
    }
}
