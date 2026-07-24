<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\Client;
use App\Models\Job;
use App\Models\Site;
use App\Models\Technician;
use App\Models\Timesheet;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Imports the Fairhaven Jobs/Timesheets/Technicians workbook into a clean database.
 *
 * The cleaning/restructuring decisions applied here are documented, with reasoning, in
 * docs/findings.md — this command is the implementation of that log, not a separate set of
 * judgement calls.
 */
class ImportWorkbook extends Command
{
    protected $signature = 'import:workbook {path? : Path to the workbook (defaults to the bundled extract)}';

    protected $description = 'Import the Fairhaven Jobs/Timesheets/Technicians workbook into a clean database';

    /**
     * One-off address correction identified in docs/findings.md #4: a single job
     * ("318 Hay St") breaks an otherwise-consistent client address ("310 Hay St") by one
     * digit. Treated as a typo, not a genuine second site; the original string is kept on
     * the job's import_notes so the correction is visible and reversible.
     */
    private const ADDRESS_CORRECTIONS = [
        '08 9221 4408' => [
            '318 Hay St' => '310 Hay St',
        ],
    ];

    /** @var array<string, Technician> technicians indexed by normalised name/abbreviation */
    private array $technicianIndex = [];

    public function handle(): int
    {
        $path = $this->argument('path') ?? database_path('data/fairhaven.xlsx');

        if (! is_file($path)) {
            $this->error("Workbook not found at {$path}");

            return self::FAILURE;
        }

        if (Client::query()->exists() || Technician::query()->exists() || Job::query()->exists()) {
            $this->error('Database already contains data. Run against a clean database (e.g. php artisan migrate:fresh) before importing.');

            return self::FAILURE;
        }

        $spreadsheet = IOFactory::load($path);

        DB::transaction(function () use ($spreadsheet) {
            $this->importTechnicians($spreadsheet->getSheetByName('Technicians'));
            $this->importJobs($spreadsheet->getSheetByName('Jobs'));
            $this->importTimesheets($spreadsheet->getSheetByName('Timesheets'));
        });

        $this->newLine();
        $this->info('Import complete:');
        $this->line(sprintf(
            '  %d clients, %d sites, %d technicians, %d jobs, %d timesheet entries.',
            Client::count(),
            Site::count(),
            Technician::count(),
            Job::count(),
            Timesheet::count(),
        ));

        return self::SUCCESS;
    }

    private function importTechnicians(Worksheet $sheet): void
    {
        foreach ($this->rows($sheet) as $row) {
            [$name, $role, $chargeRate, $costRate, $startDate, $licenceNo, $activeFlag] = $row;

            if (blank($name)) {
                continue;
            }

            $technician = Technician::create([
                'name' => $name,
                'role' => $role,
                'charge_rate' => $chargeRate,
                'cost_rate' => $costRate,
                'start_date' => $this->parseDate($startDate),
                'licence_no' => $licenceNo,
                'active' => strtoupper((string) $activeFlag) === 'Y',
            ]);

            $this->indexTechnician($technician);
        }
    }

    private function importJobs(Worksheet $sheet): void
    {
        $rows = iterator_to_array($this->rows($sheet));

        // Pass 1: work out canonical clients (by phone+email, not name — see
        // docs/findings.md #2) and the distinct sites each one operates (finding #3),
        // applying the one known address correction (finding #4) before grouping.
        $namesByPhone = [];
        $sitesByPhone = [];
        $emailByPhone = [];

        foreach ($rows as $row) {
            [, , $client, $phone, $email, $address, $suburb] = $row;

            $address = self::ADDRESS_CORRECTIONS[$phone][$address] ?? $address;

            $namesByPhone[$phone][$client] = true;
            $emailByPhone[$phone] ??= $email;
            $sitesByPhone[$phone]["{$address}|{$suburb}"] = [$address, $suburb];
        }

        /** @var array<string, Client> $clients */
        $clients = [];
        /** @var array<string, Site> $sites */
        $sites = [];

        foreach ($namesByPhone as $phone => $names) {
            // Canonical display name: the longest (most complete) variant seen.
            $canonicalName = collect(array_keys($names))->sortByDesc(fn ($n) => strlen($n))->first();

            $client = Client::create([
                'name' => $canonicalName,
                'phone' => $phone,
                'email' => $emailByPhone[$phone],
            ]);

            $clients[$phone] = $client;

            foreach ($sitesByPhone[$phone] as $key => [$address, $suburb]) {
                $sites["{$phone}|{$key}"] = Site::create([
                    'client_id' => $client->id,
                    'address' => $address,
                    'suburb' => $suburb,
                ]);
            }
        }

        // Pass 2: create the jobs themselves against the sites/technicians resolved above.
        foreach ($rows as $row) {
            [
                $jobNo, $dateBooked, , $phone, , $address, $suburb, $jobType,
                $description, $assignedTo, $status, $dateCompleted, $amount,
            ] = $row;

            $correctedAddress = self::ADDRESS_CORRECTIONS[$phone][$address] ?? $address;
            $site = $sites["{$phone}|{$correctedAddress}|{$suburb}"];

            $importNotes = null;
            if ($correctedAddress !== $address) {
                $importNotes = "Site address entered as \"{$address}, {$suburb}\" on this job; ".
                    "corrected to \"{$correctedAddress}, {$suburb}\" to match this client's other jobs ".
                    '(see docs/findings.md #4).';
            }

            Job::create([
                'job_no' => $jobNo,
                'site_id' => $site->id,
                'lead_technician_id' => $this->findTechnician($assignedTo)?->id,
                'job_type' => $jobType,
                'description' => $description,
                'status' => $this->normaliseStatus($status),
                'date_booked' => $this->parseDate($dateBooked),
                'date_completed' => $this->parseDate($dateCompleted),
                'amount_ex_gst' => $amount,
                'import_notes' => $importNotes,
            ]);
        }
    }

    private function importTimesheets(Worksheet $sheet): void
    {
        foreach ($this->rows($sheet) as $row) {
            [$technicianName, $jobNo, $date, $hours, $notes] = $row;

            $job = Job::query()->where('job_no', $jobNo)->first();

            if (! $job) {
                // e.g. J-2988, "carried over from December job book" — predates this
                // extract entirely. See docs/findings.md #9.
                $this->warn("Skipping timesheet row for {$jobNo}: no matching job in this workbook.");

                continue;
            }

            $technician = $this->findOrCreateTechnicianForTimesheet($technicianName);

            Timesheet::create([
                'job_id' => $job->id,
                'technician_id' => $technician->id,
                'date' => $this->parseDate($date),
                'hours' => $hours,
                'notes' => $notes,
            ]);
        }
    }

    /**
     * Yields each data row (below the header) as a plain, trimmed array, skipping blank rows.
     *
     * @return \Generator<int, array<int, mixed>>
     */
    private function rows(Worksheet $sheet): \Generator
    {
        $highestRow = $sheet->getHighestRow();
        $highestColumn = $sheet->getHighestColumn();

        for ($r = 2; $r <= $highestRow; $r++) {
            $values = $sheet->rangeToArray("A{$r}:{$highestColumn}{$r}", null, true, false)[0];

            $values = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $values);

            if (collect($values)->every(fn ($v) => $v === null || $v === '')) {
                continue;
            }

            yield array_map(fn ($v) => $v === '' ? null : $v, $values);
        }
    }

    private function indexTechnician(Technician $technician): void
    {
        $this->technicianIndex[strtolower($technician->name)] = $technician;

        $parts = preg_split('/\s+/', trim($technician->name));

        if (count($parts) >= 2) {
            $surname = strtolower(end($parts));
            $initial = strtolower(substr($parts[0], 0, 1));
            $this->technicianIndex["{$initial} {$surname}"] = $technician;
        }
    }

    /**
     * Matches a raw name (full, e.g. Jobs."Assigned To", or abbreviated, e.g.
     * Timesheets."Technician" — see docs/findings.md #7) against known technicians.
     * Returns null rather than creating a record — used where an unmatched name should
     * stay null (Job.lead_technician_id) rather than fabricate staff.
     */
    private function findTechnician(?string $raw): ?Technician
    {
        if (blank($raw)) {
            return null;
        }

        $key = strtolower(trim($raw));

        if (isset($this->technicianIndex[$key])) {
            return $this->technicianIndex[$key];
        }

        if (preg_match('/^([A-Za-z])\.?\s+(.+)$/', trim($raw), $m)) {
            $abbrevKey = strtolower($m[1]).' '.strtolower(trim($m[2]));

            if (isset($this->technicianIndex[$abbrevKey])) {
                return $this->technicianIndex[$abbrevKey];
            }
        }

        return null;
    }

    /**
     * As findTechnician(), but for Timesheets: a name with no match (e.g. J. Fitzsimmons)
     * is inserted as a technician with no rates on file rather than dropping their hours.
     * See docs/findings.md #8.
     */
    private function findOrCreateTechnicianForTimesheet(string $raw): Technician
    {
        $technician = $this->findTechnician($raw);

        if ($technician) {
            return $technician;
        }

        $technician = Technician::create([
            'name' => trim($raw),
            'role' => null,
            'charge_rate' => null,
            'cost_rate' => null,
            'start_date' => null,
            'licence_no' => null,
            'active' => true,
        ]);

        $this->indexTechnician($technician);

        $this->warn("\"{$raw}\" is not in the Technicians sheet — imported with no rate on file (see docs/findings.md #8).");

        return $technician;
    }

    private function normaliseStatus(string $raw): JobStatus
    {
        return match (strtolower(trim($raw))) {
            'complete', 'completed', 'done' => JobStatus::Complete,
            'in progress' => JobStatus::InProgress,
            'scheduled' => JobStatus::Scheduled,
            'open' => JobStatus::Open,
            default => throw new RuntimeException("Unrecognised job status: \"{$raw}\""),
        };
    }

    /**
     * Dates in this workbook appear in at least three formats — see docs/findings.md #6.
     * Tried in order of how common they are in the data (DD/MM/YYYY dominant, then ISO,
     * then the written "20 Jan 25" form).
     */
    private function parseDate(null|string|int $raw): ?Carbon
    {
        if (blank($raw)) {
            return null;
        }

        $raw = trim((string) $raw);

        foreach (['d/m/Y', 'Y-m-d', 'd M y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $raw);

                if ($date !== false) {
                    return $date;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        throw new RuntimeException("Unrecognised date format: \"{$raw}\"");
    }
}
