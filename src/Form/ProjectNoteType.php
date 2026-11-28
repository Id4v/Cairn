<?php

namespace App\Form;

use App\Entity\ProjectNote;
use App\Text\RichText;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A note of a project: added on the project page, edited on its own page.
 *
 * The content is rich text: HTML written with the editor (Stimulus `rich-text` controller,
 * Tiptap), sanitized on submit (`app.rich_text` sanitizer). Without JavaScript, the <textarea>
 * sends plain text, turned into paragraphs first. An editor left empty ("<p></p>") counts as blank.
 *
 * @extends AbstractType<ProjectNote>
 */
final class ProjectNoteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('content', TextareaType::class, [
            'label' => $options['content_label'],
            'help' => 'Visible par toute l’équipe. Le contenu n’est pas conservé dans l’historique.',
            'sanitize_html' => true,
            'sanitizer' => 'app.rich_text',
            // Rendered by the `rich_text_widget` block of templates/form/cairn_theme.html.twig
            'block_prefix' => 'rich_text',
            'attr' => ['rows' => $options['rows']],
        ]);

        $content = $builder->get('content');
        // Before the sanitizer (priority 10000)
        $content->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $value = $event->getData();
            if (\is_string($value) && RichText::isPlainText($value)) {
                $event->setData(RichText::fromPlainText($value));
            }
        }, 10001);
        // After it: formatting without text is no note
        $content->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $value = $event->getData();
            if (\is_string($value) && RichText::toPlainText($value) === '') {
                $event->setData('');
            }
        }, 9999);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ProjectNote::class, 'content_label' => 'Nouvelle note', 'rows' => 3]);
        $resolver->setAllowedTypes('content_label', 'string');
        $resolver->setAllowedTypes('rows', 'int');
    }
}
