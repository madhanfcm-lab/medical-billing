<?php

namespace App\Services\Consultation;

use App\Enums\Specialty;
use LogicException;

/**
 * Finds the consultation template of a specialty: its own file config/consultation_templates/<specialty>.php, else the shared basic
 * template (config/consultation_templates/basic.php) for the specialties that file lists in `applies_to`. A specialty with neither
 * (Dental has its own module) has no template. Adding a specialty template later = dropping a file named after the specialty key.
 *
 * The files are plain PHP arrays read with require (Laravel only auto-loads top-level config files, and these must stay droppable).
 */
class ConsultationTemplates
{
    /** @var array<string, ConsultationTemplate|null> */
    private array $cache = [];

    public function has(Specialty $specialty): bool
    {
        return $this->find($specialty) !== null;
    }

    public function find(Specialty $specialty): ?ConsultationTemplate
    {
        if (array_key_exists($specialty->value, $this->cache)) {
            return $this->cache[$specialty->value];
        }

        $own = $this->load($specialty->value);
        if ($own !== null) {
            return $this->cache[$specialty->value] = new ConsultationTemplate($specialty, $own);
        }

        $basic = $this->load('basic');
        if ($basic !== null && in_array($specialty->value, (array) ($basic['applies_to'] ?? []), true)) {
            $basic['title'] = $specialty->label().' consultation';

            return $this->cache[$specialty->value] = new ConsultationTemplate($specialty, $basic, true);
        }

        return $this->cache[$specialty->value] = null;
    }

    /**
     * The general consultation used when a clinic has no enabled specialty with a template of its own (nothing is enabled or changed for the
     * clinic: it is the existing basic template under the "custom" key, titled plainly "Consultation").
     */
    public function fallback(): ?ConsultationTemplate
    {
        $basic = $this->load('basic');
        if ($basic === null) {
            return null;
        }
        $basic['title'] = 'Consultation';

        return new ConsultationTemplate(Specialty::Custom, $basic, true);
    }

    public function for(Specialty $specialty): ConsultationTemplate
    {
        return $this->find($specialty) ?? throw new LogicException("No consultation template for {$specialty->value}.");
    }

    /** @return list<Specialty> every specialty that has a template */
    public function specialties(): array
    {
        return array_values(array_filter(Specialty::cases(), fn (Specialty $s) => $this->has($s)));
    }

    /** @return array<string, mixed>|null */
    private function load(string $name): ?array
    {
        $file = config_path('consultation_templates/'.$name.'.php');

        return is_file($file) ? (array) require $file : null;
    }
}
