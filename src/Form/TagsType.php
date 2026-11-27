<?php

namespace App\Form;

use App\Entity\Tag;
use App\Repository\TagRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\ChoiceList\ArrayChoiceList;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\ChoiceList\Loader\ChoiceLoaderInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Multiple tag field (Symfony UX Autocomplete / Tom Select): suggests the existing tags and creates
 * a new one from what is typed, validated with Enter (a tag name may contain spaces).
 *
 * The choices are tag names; any name is accepted (custom choice loader), and the model transformer
 * turns the names into Tag entities, existing ones first (same name whatever the case or spacing),
 * new ones otherwise (saved by the cascade of Project::$tags).
 *
 * @extends AbstractType<list<Tag>>
 */
final class TagsType extends AbstractType
{
    public function __construct(private readonly TagRepository $tags)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?iterable $tags): array => array_map(static fn (Tag $tag): string => $tag->getName(), $tags === null ? [] : [...$tags]),
            function (?array $names): array {
                $names = array_values(array_filter(array_map(static fn (mixed $name): string => Tag::clean((string) $name), $names ?? []), static fn (string $name): bool => $name !== ''));
                $existing = $this->tags->findByNames($names);

                $tags = [];
                foreach ($names as $name) {
                    if (mb_strlen($name) > Tag::MAX_LENGTH) {
                        throw new TransformationFailedException(invalidMessage: 'Le tag « {{ name }} » est trop long : {{ limit }} caractères au plus.', invalidMessageParameters: ['{{ name }}' => $name, '{{ limit }}' => (string) Tag::MAX_LENGTH]);
                    }
                    $tags[Tag::normalize($name)] ??= $existing[Tag::normalize($name)] ?? new Tag($name);
                }

                return array_values($tags);
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $tags = $this->tags;
        $resolver->setDefaults([
            'multiple' => true,
            'required' => false,
            'choice_loader' => new class($tags) implements ChoiceLoaderInterface {
                public function __construct(private readonly TagRepository $tags)
                {
                }

                public function loadChoiceList(?callable $value = null): ChoiceListInterface
                {
                    $names = array_map(static fn (Tag $tag): string => $tag->getName(), $this->tags->findAllByName());

                    return new ArrayChoiceList(array_combine($names, $names), static fn (mixed $name): string => (string) $name);
                }

                /** Any typed name is a valid choice: it becomes a new tag */
                public function loadChoicesForValues(array $values, ?callable $value = null): array
                {
                    return array_values(array_map(strval(...), $values));
                }

                public function loadValuesForChoices(array $choices, ?callable $value = null): array
                {
                    return array_values(array_map(strval(...), $choices));
                }
            },
            'autocomplete' => true,
            'attr' => [
                // Before the autocomplete controller (added by UX Autocomplete): see tag_field_controller.js
                'data-controller' => 'tag-field',
                'data-action' => 'autocomplete:pre-connect->tag-field#preConnect autocomplete:before-reset->tag-field#beforeReset autocomplete:connect->tag-field#connected',
                // Tom Select points the <label> at its own input: the hidden <select> keeps a name
                'aria-label' => 'Tags du projet',
            ],
            'tom_select_options' => [
                // Enter (or a click) adds the typed tag; Space stays a character, Tab moves on
                'create' => true,
                'persist' => false,
                'createOnBlur' => false,
                'selectOnTab' => false,
                'maxOptions' => 50,
                // Filter on each keystroke: with the default 300 ms, Enter typed right after a word
                // could pick the suggestion highlighted for the previous letters
                'refreshThrottle' => 0,
            ],
            'create_option_text' => 'Créer le tag %placeholder%',
            'no_results_found_text' => 'Aucun tag ne correspond',
            'no_more_results_text' => 'Pas d’autre tag',
            'loading_more_text' => 'Chargement…',
            'invalid_message' => 'Un tag a {{ limit }} caractères au plus.',
            'invalid_message_parameters' => ['{{ limit }}' => (string) Tag::MAX_LENGTH],
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
