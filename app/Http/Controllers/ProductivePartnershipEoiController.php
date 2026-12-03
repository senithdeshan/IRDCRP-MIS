<?php

namespace App\Http\Controllers;

use App\Models\ProductivePartnershipEoi;
use App\Models\ProductivePartnershipEoiInterviewHistory;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ProductivePartnershipEoiController extends Controller
{
    private const TEMPLATE_COLUMNS = [
        'EOI Number',
        '2.1 Name of the Organization',
        '2.2 Number of Members',
        '2.3 Legal Status',
        '2.4 Place of Registration',
        '2.5.1 Registration Number',
        '2.5.2 Registration Date',
        '2.6 Name of the Contact Person',
        '2.7 Designation of the Contact Person',
        '2.8 Telephone Number of the Contact Person',
        '2.9 Registered Address of the Organization',
        '2.10 email Address of the Contact Person',
        '2.11 Proposed Business Location Address',
        'Province',
        'District',
        'Divisional_Secretariat_DS_Division',
        '3.1 Title of the Business Proposal',
        '3.2 Sector',
        '4.7 Proposed Total Investment (Rs)',
        '4.7.1 Expected Grant from IRDCRP (Rs.)',
        '5.1 Completeness of Application with Mandatory Requirement',
        '5.1.2 Status after Initial Desk Review',
        '5.1.3 Date of Initial Screening',
        '_id',
        '_uuid',
        '_submission_time',
        '_validation_status',
        '_notes',
        '_status',
        'GN Division',
        'ASC',
    ];

    public function create(): View
    {
        $locationColumns = ['province', 'district', 'ds_division', 'gn_division', 'as_centre'];
        $locationRecords = DB::table('productive_partnership_eois')->select($locationColumns)
            ->whereNotNull('province')->whereNotNull('district')->whereNotNull('ds_division')
            ->union(DB::table('tank_registrations')->select($locationColumns)
                ->whereNotNull('province')->whereNotNull('district')->whereNotNull('ds_division'))
            ->get();

        return view('productive-partnership-eois.create', [
            'administrativeDivisions' => config('admin_divisions.provinces', []),
            'sectors' => YouthWomenApplicantController::BUSINESS_SECTORS,
            'locationRecords' => $locationRecords,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ProductivePartnershipEoi::create($this->validatedSingleEntry($request));

        return redirect()->route('selected-eois.index')->with('status', 'The EOI record was added successfully.');
    }

    public function editEntry(ProductivePartnershipEoi $eoi): View
    {
        $locationColumns = ['province', 'district', 'ds_division', 'gn_division', 'as_centre'];
        $locationRecords = DB::table('productive_partnership_eois')->select($locationColumns)
            ->whereNotNull('province')->whereNotNull('district')->whereNotNull('ds_division')
            ->union(DB::table('tank_registrations')->select($locationColumns)
                ->whereNotNull('province')->whereNotNull('district')->whereNotNull('ds_division'))->get();

        return view('productive-partnership-eois.edit', [
            'eoi' => $eoi,
            'administrativeDivisions' => config('admin_divisions.provinces', []),
            'sectors' => YouthWomenApplicantController::BUSINESS_SECTORS,
            'locationRecords' => $locationRecords,
        ]);
    }

    public function updateEntry(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        $eoi->update($this->validatedSingleEntry($request, $eoi));

        return redirect()->route('selected-eois.show', [$eoi, 'from' => $request->input('from')])->with('status', 'EOI details updated successfully.');
    }

    protected function validatedSingleEntry(Request $request, ?ProductivePartnershipEoi $eoi = null): array
    {
        $divisions = config('admin_divisions.provinces', []);
        $province = $request->input('province');
        $district = $request->input('district');
        $districts = is_string($province) ? ($divisions[$province] ?? []) : [];
        $dsDivisions = is_string($district) ? ($districts[$district] ?? []) : [];
        $rules = [];
        foreach (['organization_name', 'legal_status', 'contact_person_name', 'contact_person_designation', 'business_proposal_title'] as $field) {
            $rules[$field] = ['required', 'string', 'max:255'];
        }
        foreach (['place_of_registration', 'registration_number', 'completeness_mandatory_requirement', 'initial_desk_review_status'] as $field) {
            $rules[$field] = ['nullable', 'string', 'max:255'];
        }
        $data = $request->validate(array_merge($rules, [
            'eoi_number' => [
                'bail', 'required', 'string', 'max:255',
                ...($eoi && $request->input('eoi_number') === $eoi->eoi_number ? [] : ['regex:~\AEOI/PP/(?:19[0-9]{2}|[2-9][0-9]{3})/[1-9][0-9]{0,4}/[0-9]+\z~']),
                function ($attribute, $value, $fail) {
                    if (ProductivePartnershipEoi::parseEoiNumber($value)['call_number'] > 65535) {
                        $fail('The call number in the EOI number must be between 1 and 65535.');
                    }
                },
                Rule::unique('productive_partnership_eois', 'eoi_number')->ignore($eoi),
            ],
            'number_of_members' => ['required', 'integer', 'between:1,4294967295'],
            'registration_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'contact_person_telephone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{7,30}$/', 'regex:/^(?:\D*\d){7,15}\D*$/'],
            'contact_person_email' => ['required', 'email', 'max:255'],
            'organization_registered_address' => ['required', 'string', 'max:5000'],
            'proposed_business_location_address' => ['required', 'string', 'max:5000'],
            'province' => ['required', 'string', Rule::in(array_keys($divisions))],
            'district' => ['required', 'string', Rule::in(array_keys($districts))],
            'ds_division' => ['required', 'string', Rule::in($dsDivisions)],
            'gn_division' => ['nullable', 'string', 'max:255'],
            'as_centre' => ['nullable', 'string', 'max:255'],
            'sector' => ['required', 'string', Rule::in(YouthWomenApplicantController::BUSINESS_SECTORS)],
            'proposed_total_investment' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'expected_grant_irdcrp' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99', 'lte:proposed_total_investment'],
            'initial_screening_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'kobo_id' => ['nullable', 'string', 'max:255'],
            'kobo_uuid' => ['nullable', 'uuid'],
            'submission_time' => ['nullable', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'],
            'validation_status' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
        ]), [
            'district.in' => 'Choose a district belonging to the selected province.',
            'ds_division.in' => 'Choose a DS division belonging to the selected district.',
            'sector.in' => 'Choose a valid sector from the list.',
            'eoi_number.required' => 'Enter the EOI number in the format EOI/PP/YYYY/CALL/NUMBER.',
            'number_of_members.integer' => 'Enter the number of members as a whole number.',
            'number_of_members.between' => 'The number of members must be at least 1.',
            'registration_date.date_format' => 'Enter a valid registration date.',
            'registration_date.before_or_equal' => 'The registration date cannot be in the future.',
            'contact_person_email.email' => 'Enter a valid email address.',
            'province.in' => 'Choose a valid province from the list.',
            'proposed_total_investment.numeric' => 'Enter the proposed investment as a number.',
            'proposed_total_investment.decimal' => 'Use no more than two decimal places for the proposed investment.',
            'proposed_total_investment.gt' => 'The proposed investment must be greater than zero.',
            'expected_grant_irdcrp.numeric' => 'Enter the expected grant as a number.',
            'expected_grant_irdcrp.decimal' => 'Use no more than two decimal places for the expected grant.',
            'expected_grant_irdcrp.min' => 'The expected grant cannot be negative.',
            'initial_screening_date.date_format' => 'Enter a valid initial screening date.',
            'initial_screening_date.before_or_equal' => 'The initial screening date cannot be in the future.',
            'submission_time.date_format' => 'Enter a valid submission date and time.',
            'submission_time.before_or_equal' => 'The submission date and time cannot be in the future.',
            'contact_person_telephone.regex' => 'Enter a valid telephone number using 7-15 digits. You may include +, spaces, parentheses or hyphens.',
            'expected_grant_irdcrp.lte' => 'The expected grant cannot exceed the proposed total investment.',
            'eoi_number.unique' => 'This EOI number already exists. Enter a unique EOI number.',
            'eoi_number.regex' => 'Use EOI/PP/YYYY/CALL/NUMBER, for example EOI/PP/2026/1/131. The call number must be greater than zero.',
        ]);

        return $data;
    }

    public function index(Request $request): View
    {
        $query = $this->filteredQuery($request);
        $stageQuery = clone $query;

        return view('productive-partnership-eois.index', [
            'eois' => $query->latest()->paginate(15)->withQueryString(),
            'summary' => $this->summary(clone $stageQuery),
            'periodSummary' => $this->periodSummary($stageQuery),
            'geographicSummary' => $this->geographicSummary($stageQuery),
            'stageCounts' => ProductivePartnershipEoi::query()
                ->select('initial_stage', DB::raw('count(*) as total'))
                ->groupBy('initial_stage')
                ->pluck('total', 'initial_stage'),
            'reviewStatusCounts' => ProductivePartnershipEoi::query()
                ->select('initial_desk_review_status', DB::raw('count(*) as total'))
                ->groupBy('initial_desk_review_status')
                ->pluck('total', 'initial_desk_review_status'),
            'provinceCounts' => $this->provinceCounts(),
            'administrativeDivisions' => config('admin_divisions.provinces', []),
            'provinces' => array_keys(config('admin_divisions.provinces', [])),
            'reviewStatuses' => ProductivePartnershipEoi::query()
                ->whereNotNull('initial_desk_review_status')
                ->distinct()
                ->orderBy('initial_desk_review_status')
                ->pluck('initial_desk_review_status'),
            'eoiYears' => ProductivePartnershipEoi::query()
                ->whereNotNull('eoi_year')
                ->distinct()
                ->orderByDesc('eoi_year')
                ->pluck('eoi_year'),
            'eoiCallNumbers' => $this->callNumbersForYear($request),
        ]);
    }

    public function reviewedInterviews(Request $request): View
    {
        $query = $this->filteredQuery($request)->where('initial_stage', true);
        $this->applyReviewedInterviewFilters($query, $request);
        $stageQuery = clone $query;

        $sortableColumns = [
            'eoi_number' => 'eoi_number',
            'organization_name' => 'organization_name',
            'contact_person_name' => 'contact_person_name',
            'province' => 'province',
            'sector' => 'sector',
            'interview_marks' => 'interview_marks',
            'interview_status' => 'interview_status',
        ];
        $sort = $request->query('sort');
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        if (is_string($sort) && isset($sortableColumns[$sort])) {
            $query->orderBy($sortableColumns[$sort], $direction);
            if ($sort === 'province') {
                $query->orderBy('district', $direction);
            }
            $query->orderBy('id', $direction);
        } else {
            $query->latest();
        }

        return view('productive-partnership-eois.reviewed-interviews', [
            'eois' => $query->paginate(15)->withQueryString(),
            'interviewStatuses' => ProductivePartnershipEoi::INTERVIEW_STATUSES,
            'summary' => [
                'total' => (clone $stageQuery)->count(),
                'passed' => (clone $stageQuery)->whereIn('interview_status', ProductivePartnershipEoi::VERIFICATION_PASS_STATUSES)->count(),
                'not_passed' => (clone $stageQuery)->whereIn('interview_status', ['ineligible', 'resubmit'])->count(),
            ],
            'interviewStatusCounts' => (clone $stageQuery)
                ->select('interview_status', DB::raw('count(*) as total'))
                ->groupBy('interview_status')
                ->pluck('total', 'interview_status'),
            'nextStepSummary' => [
                'verification' => (clone $stageQuery)->whereIn('interview_status', ProductivePartnershipEoi::VERIFICATION_PASS_STATUSES)->count(),
                'not_passed' => (clone $stageQuery)->whereIn('interview_status', ['ineligible', 'resubmit'])->count(),
                'pending' => (clone $stageQuery)->whereNull('interview_status')->count(),
            ],
            'periodSummary' => $this->periodSummary($stageQuery),
            'geographicSummary' => $this->geographicSummary($stageQuery),
            'administrativeDivisions' => config('admin_divisions.provinces', []),
            'provinces' => array_keys(config('admin_divisions.provinces', [])),
            'eoiYears' => ProductivePartnershipEoi::query()
                ->whereNotNull('eoi_year')
                ->distinct()
                ->orderByDesc('eoi_year')
                ->pluck('eoi_year'),
            'eoiCallNumbers' => $this->callNumbersForYear($request),
        ]);
    }

    public function fieldVisits(Request $request): View
    {
        $query = $this->filteredQuery($request)
            ->where('initial_stage', true)
            ->whereIn('interview_status', ProductivePartnershipEoi::VERIFICATION_PASS_STATUSES);

        if ($status = $request->string('verification_status')->trim()->toString()) {
            $query->where('verification_status', $status);
        }

        $stageQuery = clone $query;

        return view('productive-partnership-eois.field-visits', [
            'eois' => $query->latest()->paginate(15)->withQueryString(),
            'summary' => [
                'total' => (clone $stageQuery)->count(),
                'pending' => (clone $stageQuery)->where('verification_status', 'pending')->count(),
                'approved' => (clone $stageQuery)->where('verification_status', 'approved')->count(),
                'not_approved' => (clone $stageQuery)->where('verification_status', 'not_approved')->count(),
            ],
            'periodSummary' => $this->periodSummary($stageQuery),
            'geographicSummary' => $this->geographicSummary($stageQuery),
            'verificationStatuses' => [
                'pending' => 'Pending',
                'approved' => 'Approved',
                'not_approved' => 'Not Approved',
            ],
            'administrativeDivisions' => config('admin_divisions.provinces', []),
            'provinces' => array_keys(config('admin_divisions.provinces', [])),
            'eoiYears' => ProductivePartnershipEoi::query()
                ->whereNotNull('eoi_year')
                ->distinct()
                ->orderByDesc('eoi_year')
                ->pluck('eoi_year'),
            'eoiCallNumbers' => $this->callNumbersForYear($request),
        ]);
    }

    public function updateInterviewMarks(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        $data = $request->validate([
            'interview_marks' => ['required', 'numeric', 'min:0', 'max:100'],
            'interview_status' => ['required', Rule::in(array_keys(ProductivePartnershipEoi::INTERVIEW_STATUSES))],
            'interview_notes' => ['nullable', 'string'],
        ]);

        $previousInterviewStatus = $eoi->interview_status;
        $passedInterview = in_array($data['interview_status'], ProductivePartnershipEoi::VERIFICATION_PASS_STATUSES, true);
        $data['verification_stage'] = $passedInterview;

        if (($data['interview_status'] ?? null) === 'resubmit' && ! $eoi->interview_resubmitted_at) {
            $data['interview_resubmitted_at'] = now();
        }

        if ($passedInterview) {
            $data['verification_status'] = $eoi->verification_status === 'approved' ? 'approved' : 'pending';
            if ($data['verification_status'] === 'pending') {
                $data['approved_at'] = null;
                $data['verified_at'] = null;
            }
        } else {
            $data['verification_status'] = 'not_approved';
            $data['approved_at'] = null;
            $data['verified_at'] = now();
        }

        $eoi->update($data);

        ProductivePartnershipEoiInterviewHistory::create([
            'productive_partnership_eoi_id' => $eoi->id,
            'from_interview_status' => $previousInterviewStatus,
            'to_interview_status' => $data['interview_status'],
            'interview_marks' => $data['interview_marks'],
            'interview_notes' => $data['interview_notes'] ?? null,
            'changed_by_user_id' => $request->user()?->id,
            'changed_at' => now(),
        ]);

        return back()->with('status', $passedInterview
            ? 'Interview review saved. EOI progression was updated from the selected review status.'
            : 'Interview review saved. This status does not advance to Verification Field Visit.');
    }

    public function updateVerificationStatus(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        abort_unless($eoi->initial_stage && $eoi->passesInterviewReview(), 404);

        $data = $request->validate([
            'verification_status' => ['required', 'in:approved,not_approved,pending'],
            'verification_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data['approved_at'] = $data['verification_status'] === 'approved' ? ($eoi->approved_at ?? now()) : null;
        $data['verified_at'] = $data['verification_status'] === 'pending' ? null : now();

        $eoi->update($data);

        return redirect()->route('field-visits.index', $request->query())
            ->with('status', 'Verification field visit status updated successfully.');
    }

    public function approved(Request $request): View
    {
        $query = $this->filteredQuery($request)->where('verification_status', 'approved');
        $this->applyProposalTrackingFilter($query, $request);
        $stageQuery = clone $query;

        return view('productive-partnership-eois.approved', [
            'eois' => $query->latest('approved_at')->paginate(15)->withQueryString(),
            'summary' => [
                'total' => (clone $stageQuery)->count(),
                'received_draft' => (clone $stageQuery)->where(function ($query) {
                    $query->whereNotNull('fop_agreement_tracking->draft_proposal_fop->date')
                        ->orWhereNotNull('fop_agreement_tracking->pmu_received_draft_fp_from_po->date');
                })->count(),
                'isf_completed' => (clone $stageQuery)->whereNotNull('fop_agreement_tracking->pmu_received_fp_from_isf->date')->count(),
                'iec_completed' => (clone $stageQuery)->where(function ($query) {
                    $query->whereNotNull('fop_agreement_tracking->iec_evaluation->date')
                        ->orWhereNotNull('fop_agreement_tracking->pmu_received->date');
                })->count(),
                'nsc_completed' => (clone $stageQuery)->whereNotNull('fop_agreement_tracking->nsc_submission->date')->count(),
                'agreement_signed' => (clone $stageQuery)->whereNotNull('fop_agreement_tracking->agreement_sign->date')->count(),
            ],
            'periodSummary' => $this->periodSummary($stageQuery),
            'geographicSummary' => $this->geographicSummary($stageQuery),
            'trackingSteps' => ProductivePartnershipEoi::AGREEMENT_TRACKING_STAGES,
            'eoiYears' => ProductivePartnershipEoi::query()->whereNotNull('eoi_year')->distinct()->orderByDesc('eoi_year')->pluck('eoi_year'),
            'eoiCallNumbers' => $this->callNumbersForYear($request),
        ]);
    }

    public function editApproved(ProductivePartnershipEoi $eoi): View
    {
        abort_unless($eoi->verification_status === 'approved', 404);

        return view('productive-partnership-eois.approved-edit', [
            'eoi' => $eoi,
        ]);
    }

    public function updateApproved(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        abort_unless($eoi->verification_status === 'approved', 404);

        $data = $request->validate([
            'pre_construction_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'pre_construction_notes' => ['nullable', 'string', 'max:5000'],
            'pre_construction_images' => ['array'],
            'pre_construction_images.*' => ['image', 'max:5120'],
            'during_construction_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'during_construction_notes' => ['nullable', 'string', 'max:5000'],
            'during_construction_images' => ['array'],
            'during_construction_images.*' => ['image', 'max:5120'],
            'post_construction_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'post_construction_notes' => ['nullable', 'string', 'max:5000'],
            'post_construction_images' => ['array'],
            'post_construction_images.*' => ['image', 'max:5120'],
            'business_registration_image' => ['nullable', 'image', 'max:5120'],
            'business_proposal_pdf' => ['nullable', 'mimes:pdf', 'max:10240'],
        ]);

        foreach (['pre_construction_images', 'during_construction_images', 'post_construction_images'] as $field) {
            $data[$field] = [
                ...($eoi->{$field} ?? []),
                ...$this->storeUploads($request, $field, 'productive-partnership/'.$eoi->id.'/'.$field),
            ];
        }

        if ($request->hasFile('business_registration_image')) {
            $data['business_registration_image'] = $request->file('business_registration_image')
                ->store('productive-partnership/'.$eoi->id.'/business-registration', 'public');
        }

        if ($request->hasFile('business_proposal_pdf')) {
            $data['business_proposal_pdf'] = $request->file('business_proposal_pdf')
                ->store('productive-partnership/'.$eoi->id.'/business-proposal', 'public');
        }

        $eoi->update($data);

        return redirect()->route('approved-farmer-producer-groups.index')->with('status', 'Approved farmer producer group updated successfully.');
    }

    public function updateAgreementTracking(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        abort_unless($eoi->verification_status === 'approved', 404);

        $request->validate([
            'fop_agreement_tracking' => ['array'],
            'fop_agreement_tracking.*.date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fop_agreement_tracking.*.value' => ['nullable', 'string', 'max:255'],
        ]);

        $input = $request->input('fop_agreement_tracking', []);
        $tracking = [];

        foreach (ProductivePartnershipEoi::AGREEMENT_TRACKING_STAGES as $key => $label) {
            $date = $input[$key]['date'] ?? null;
            $value = trim((string) ($input[$key]['value'] ?? ''));

            if (! filled($date) && ! filled($value)) {
                continue;
            }

            $tracking[$key] = [
                'date' => filled($date) ? $date : null,
                'value' => filled($value) ? $value : null,
            ];
        }

        $eoi->update([
            'fop_agreement_tracking' => $tracking ?: null,
        ]);

        return redirect()->route('approved-farmer-producer-groups.index', $request->query())
            ->with('status', 'Proposal tracking updated successfully.');
    }

    public function updateFullProposalStatus(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        abort_unless($eoi->verification_status === 'approved', 404);

        $data = $request->validate([
            'full_proposal_status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'full_proposal_notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $eoi->update([
            'full_proposal_status' => $data['full_proposal_status'],
            'full_proposal_notes' => $data['full_proposal_notes'] ?? null,
            'full_proposal_reviewed_at' => $data['full_proposal_status'] === 'pending' ? null : now(),
        ]);

        return redirect()->route('full-proposals.index')->with('status', 'Full proposal status updated successfully.');
    }

    public function agreementSignFop(Request $request): View
    {
        $query = $this->filteredQuery($request)
            ->where('verification_status', 'approved')
            ->where('full_proposal_status', 'approved')
            ->whereNotNull('fop_agreement_tracking->agreement_sign->date');
        $this->applyPaymentStatusFilter($query, $request);
        $stageQuery = clone $query;

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($builder) use ($search) {
                $builder
                    ->where('eoi_number', 'like', "%{$search}%")
                    ->orWhere('organization_name', 'like', "%{$search}%")
                    ->orWhere('business_proposal_title', 'like', "%{$search}%")
                    ->orWhere('contact_person_name', 'like', "%{$search}%");
            });
        }

        return view('productive-partnership-eois.agreement-sign-fop', [
            'eois' => $query->latest('full_proposal_reviewed_at')->paginate(15)->withQueryString(),
            'summary' => ['total' => (clone $stageQuery)->count(), ...$this->financialTotals(clone $stageQuery)],
            'periodSummary' => $this->periodSummary($stageQuery),
            'geographicSummary' => $this->geographicSummary($stageQuery),
            'provinces' => array_keys(config('admin_divisions.provinces', [])),
            'administrativeDivisions' => config('admin_divisions.provinces', []),
            'eoiYears' => ProductivePartnershipEoi::query()->whereNotNull('eoi_year')->distinct()->orderByDesc('eoi_year')->pluck('eoi_year'),
            'eoiCallNumbers' => $this->callNumbersForYear($request),
        ]);
    }

    public function updateAgreementEoiData(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        abort_unless($eoi->verification_status === 'approved'
            && $eoi->full_proposal_status === 'approved'
            && filled(data_get($eoi->fop_agreement_tracking, 'agreement_sign.date')), 403);
        $rules = [
            'agreement_sign_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'full_proposal' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'attachments' => ['sometimes', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png', 'max:20480'],
        ];
        foreach (['investment', 'tr1', 'tr2', 'tr3', 'revised'] as $stage) {
            if ($stage !== 'investment') {
                $rules["{$stage}.date"] = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', "required_with:{$stage}.own,{$stage}.loan,{$stage}.grant"];
            }
            foreach (['own', 'loan', 'grant'] as $source) {
                $rules["{$stage}.{$source}"] = [$stage === 'investment' ? 'required' : 'nullable', 'numeric', 'regex:/^\d+(?:\.\d{1,2})?$/', 'min:0', 'max:999999999999.99', 'decimal:0,2'];
            }
        }
        $validated = $request->validateWithBag('agreementData', $rules, [
            '*.regex' => 'Enter a valid amount with no more than two decimal places.',
        ]);
        $data = $eoi->agreement_eoi_data ?? [];
        $data['agreement_sign_date'] = $validated['agreement_sign_date'] ?? ($data['agreement_sign_date'] ?? null);
        foreach (['investment', 'tr1', 'tr2', 'tr3', 'revised'] as $stage) {
            $data[$stage] = $validated[$stage] ?? [];
            $cents = 0;
            foreach (['own', 'loan', 'grant'] as $source) {
                $cents += (int) round((float) ($data[$stage][$source] ?? 0) * 100);
            }
            $data[$stage]['total'] = number_format($cents / 100, 2, '.', '');
        }

        $oldPaths = [];
        if ($request->hasFile('full_proposal')) {
            if (filled(data_get($data, 'full_proposal.path'))) {
                $oldPaths[] = $data['full_proposal']['path'];
            }
            $file = $request->file('full_proposal');
            $data['full_proposal'] = [
                'path' => $file->store('productive-partnership/'.$eoi->id.'/agreement-documents', 'local'),
                'name' => $file->getClientOriginalName(),
            ];
        }

        $savedAttachments = $data['attachments'] ?? [];
        foreach ($request->file('attachments', []) as $file) {
            $key = (string) count($savedAttachments);
            $savedAttachments[$key] = [
                'path' => $file->store('productive-partnership/'.$eoi->id.'/agreement-documents', 'local'),
                'name' => $file->getClientOriginalName(),
            ];
        }
        if ($savedAttachments !== []) {
            $data['attachments'] = $savedAttachments;
        }

        $eoi->update(['agreement_eoi_data' => $data]);
        foreach ($oldPaths as $oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return back()->with('status', 'Financial data updated successfully.');
    }

    public function downloadAgreementDocument(ProductivePartnershipEoi $eoi, string $document)
    {
        abort_unless($eoi->verification_status === 'approved'
            && $eoi->full_proposal_status === 'approved'
            && filled(data_get($eoi->fop_agreement_tracking, 'agreement_sign.date')), 403);
        $data = $eoi->agreement_eoi_data ?? [];
        $file = $document === 'proposal' ? ($data['full_proposal'] ?? null) : ($data['attachments'][$document] ?? null);
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    public function show(ProductivePartnershipEoi $eoi): View
    {
        if (auth()->user()?->role === 'super_admin') {
            $eoi->load(['interviewHistories.changedBy']);
        }

        return view('productive-partnership-eois.show', [
            'eoi' => $eoi,
        ]);
    }

    protected function importExtensions(): array
    {
        return ['xlsx'];
    }

    protected function prepareImportedPayload(array $payload, ?ProductivePartnershipEoi $existing): array
    {
        return $payload;
    }

    private function readImportCsv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        while (($row = fgetcsv($handle)) !== false) {
            if ($rows === [] && isset($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'eoi_file' => ['required', 'file', 'mimes:'.implode(',', $this->importExtensions()), 'max:15360'],
        ]);

        $file = $request->file('eoi_file');
        $extension = strtolower($file->getClientOriginalExtension());

        $rows = match ($extension) {
            'xlsx' => $this->readXlsx($file->getRealPath()),
            'csv', 'txt' => in_array($extension, $this->importExtensions(), true) ? $this->readImportCsv($file->getRealPath()) : throw ValidationException::withMessages(['eoi_file' => 'Please upload a .xlsx Excel file.']),
            default => throw ValidationException::withMessages([
                'eoi_file' => 'Please upload a .xlsx Excel file.',
            ]),
        };

        $headers = array_map(fn ($header) => $this->fieldForHeader((string) $header), array_shift($rows) ?? []);
        $imported = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $payload = $this->payloadFromImportRow($headers, $row);

            if (empty($payload['eoi_number'])) {
                $skipped++;

                continue;
            }

            $payload['imported_at'] = now();
            $existing = ProductivePartnershipEoi::where('eoi_number', $payload['eoi_number'])->first();
            $payload = $this->prepareImportedPayload($payload, $existing);
            ProductivePartnershipEoi::updateOrCreate(['eoi_number' => $payload['eoi_number']], $payload);
            $existing ? $updated++ : $imported++;
        }

        $saved = $imported + $updated;

        return redirect()->route('selected-eois.index')->with('status', "Import finished: {$imported} added, {$updated} updated, {$skipped} skipped.");
    }

    public function updateInitialStage(Request $request, ProductivePartnershipEoi $eoi): RedirectResponse
    {
        $data = $request->validate([
            'initial_stage' => ['required', 'boolean'],
        ]);

        $eoi->update([
            'initial_stage' => (bool) $data['initial_stage'],
            ...((bool) $data['initial_stage'] ? [] : [
                'verification_stage' => false,
                'verification_status' => 'pending',
                'approved_at' => null,
                'verified_at' => null,
            ]),
        ]);

        return back()->with('status', 'Initial Stage updated successfully.');
    }

    public function destroy(ProductivePartnershipEoi $eoi): RedirectResponse
    {
        $eoi->delete();

        return redirect()->route('selected-eois.index')->with('status', 'EOI record deleted successfully.');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo $this->makeXlsx([self::TEMPLATE_COLUMNS]);
        }, 'component-1-2-selected-all-eoi-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $fileName = 'component-1-2-selected-all-eoi-export.xlsx';
        $eois = $this->filteredQuery($request)->latest()->get();
        $rows = [[...self::TEMPLATE_COLUMNS, 'Initial Stage']];

        foreach ($eois as $eoi) {
            $rows[] = [
                $eoi->eoi_number,
                $eoi->organization_name,
                $eoi->number_of_members,
                $eoi->legal_status,
                $eoi->place_of_registration,
                $eoi->registration_number,
                optional($eoi->registration_date)->format('Y-m-d'),
                $eoi->contact_person_name,
                $eoi->contact_person_designation,
                $eoi->contact_person_telephone,
                $eoi->organization_registered_address,
                $eoi->contact_person_email,
                $eoi->proposed_business_location_address,
                $eoi->province,
                $eoi->district,
                $eoi->ds_division,
                $eoi->business_proposal_title,
                $eoi->sector,
                $eoi->proposed_total_investment,
                $eoi->expected_grant_irdcrp,
                $eoi->completeness_mandatory_requirement,
                $eoi->initial_desk_review_status,
                optional($eoi->initial_screening_date)->format('Y-m-d'),
                $eoi->kobo_id,
                $eoi->kobo_uuid,
                optional($eoi->submission_time)->format('Y-m-d H:i:s'),
                $eoi->validation_status,
                $eoi->notes,
                $eoi->status,
                $eoi->gn_division,
                $eoi->as_centre,
                $eoi->initial_stage ? 'Yes' : 'No',
            ];
        }

        return response()->streamDownload(function () use ($rows) {
            echo $this->makeXlsx($rows);
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function filteredQuery(Request $request)
    {
        $query = ProductivePartnershipEoi::query();

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($builder) use ($search) {
                $builder
                    ->where('eoi_number', 'like', "%{$search}%")
                    ->orWhere('organization_name', 'like', "%{$search}%")
                    ->orWhere('registration_number', 'like', "%{$search}%")
                    ->orWhere('contact_person_name', 'like', "%{$search}%")
                    ->orWhere('contact_person_telephone', 'like', "%{$search}%")
                    ->orWhere('business_proposal_title', 'like', "%{$search}%");
            });
        }

        foreach (['province', 'district', 'sector', 'initial_desk_review_status'] as $filter) {
            if ($value = $request->string($filter)->trim()->toString()) {
                $query->where($filter, $value);
            }
        }

        if ($request->filled('eoi_year')) {
            $query->where('eoi_year', $request->integer('eoi_year'));
        }

        if ($request->filled('eoi_call_number')) {
            $query->where('eoi_call_number', $request->integer('eoi_call_number'));
        }

        if ($request->filled('initial_stage')) {
            $query->where('initial_stage', $request->boolean('initial_stage'));
        }

        $sortable = ['eoi_number', 'organization_name', 'province', 'district', 'sector', 'proposed_total_investment', 'expected_grant_irdcrp', 'initial_stage', 'number_of_members', 'contact_person_name', 'contact_person_telephone', 'business_proposal_title', 'initial_desk_review_status', 'interview_marks', 'interview_status', 'verification_status', 'verification_stage', 'approved_at', 'full_proposal_reviewed_at'];
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';
        if ($sort === 'agreement_signed_date') {
            $query->orderBy('fop_agreement_tracking->agreement_sign->date', $direction);
        } elseif ($sort === 'payment_status') {
            $query->orderByRaw("CASE WHEN JSON_EXTRACT(agreement_eoi_data, '$.tr3.date') IS NOT NULL THEN 3 WHEN JSON_EXTRACT(agreement_eoi_data, '$.tr2.date') IS NOT NULL THEN 2 WHEN JSON_EXTRACT(agreement_eoi_data, '$.tr1.date') IS NOT NULL THEN 1 ELSE 0 END {$direction}");
        } elseif ($sort === 'proposal_tracking') {
            $query->orderByRaw("CASE WHEN JSON_EXTRACT(fop_agreement_tracking, '$.agreement_sign.date') IS NOT NULL THEN 7 WHEN JSON_EXTRACT(fop_agreement_tracking, '$.nsc_submission.date') IS NOT NULL THEN 6 WHEN JSON_EXTRACT(fop_agreement_tracking, '$.iec_evaluation.date') IS NOT NULL OR JSON_EXTRACT(fop_agreement_tracking, '$.pmu_received.date') IS NOT NULL THEN 5 WHEN JSON_EXTRACT(fop_agreement_tracking, '$.handed_over_iec.date') IS NOT NULL THEN 4 WHEN JSON_EXTRACT(fop_agreement_tracking, '$.pmu_received_fp_from_isf.date') IS NOT NULL THEN 3 WHEN JSON_EXTRACT(fop_agreement_tracking, '$.fp_handed_over_to_isf.date') IS NOT NULL THEN 2 WHEN JSON_EXTRACT(fop_agreement_tracking, '$.draft_proposal_fop.date') IS NOT NULL OR JSON_EXTRACT(fop_agreement_tracking, '$.pmu_received_draft_fp_from_po.date') IS NOT NULL THEN 1 ELSE 0 END {$direction}");
        } elseif (in_array($sort, $sortable, true)) {
            $query->orderBy($sort, $direction);
            if ($sort === 'province') {
                $query->orderBy('district', $direction);
            }
        }

        return $query;
    }

    private function applyReviewedInterviewFilters($query, Request $request): void
    {
        $this->applyInterviewStatusFilter($query, $request);

        match ($request->string('next_step')->trim()->toString()) {
            'verification' => $query->whereIn('interview_status', ProductivePartnershipEoi::VERIFICATION_PASS_STATUSES),
            'not_passed' => $query->whereIn('interview_status', ['ineligible', 'resubmit']),
            'pending' => $query->whereNull('interview_status'),
            default => null,
        };
    }

    private function applyInterviewStatusFilter($query, Request $request): void
    {
        if ($status = $request->string('interview_status')->trim()->toString()) {
            $query->where('interview_status', $status);
        }
    }

    private function callNumbersForYear(Request $request)
    {
        return ProductivePartnershipEoi::query()
            ->when(
                $request->filled('eoi_year'),
                fn ($query) => $query->where('eoi_year', $request->integer('eoi_year'))
            )
            ->whereNotNull('eoi_call_number')
            ->distinct()
            ->orderBy('eoi_call_number')
            ->pluck('eoi_call_number');
    }

    private function summary($query): array
    {
        return [
            'total' => (clone $query)->count(),
            'initial_yes' => (clone $query)->where('initial_stage', true)->count(),
            'initial_no' => (clone $query)->where('initial_stage', false)->count(),
        ];
    }

    private function applyPaymentStatusFilter($query, Request $request): void
    {
        $status = $request->string('payment_status')->toString();
        if ($status === 'awaiting_tranche_1') {
            $query->whereNull('agreement_eoi_data->tr1->date');
        } elseif (in_array($status, ['tranche_1_completed', 'tranche_2_completed', 'tranche_3_completed'], true)) {
            $through = ['tranche_1_completed' => 1, 'tranche_2_completed' => 2, 'tranche_3_completed' => 3][$status];
            for ($index = 1; $index <= $through; $index++) {
                $query->whereNotNull("agreement_eoi_data->tr{$index}->date");
            }
            if ($through < 3) {
                $query->whereNull('agreement_eoi_data->tr'.($through + 1).'->date');
            }
        }
    }

    private function applyProposalTrackingFilter($query, Request $request): void
    {
        $step = $request->string('proposal_status')->toString();
        if (array_key_exists($step, ProductivePartnershipEoi::AGREEMENT_TRACKING_STAGES)) {
            if ($step === 'draft_proposal_fop') {
                $query->where(function ($builder) {
                    $builder->whereNotNull('fop_agreement_tracking->draft_proposal_fop->date')
                        ->orWhereNotNull('fop_agreement_tracking->pmu_received_draft_fp_from_po->date');
                });

                return;
            }

            if ($step === 'iec_evaluation') {
                $query->where(function ($builder) {
                    $builder->whereNotNull('fop_agreement_tracking->iec_evaluation->date')
                        ->orWhereNotNull('fop_agreement_tracking->pmu_received->date');
                });

                return;
            }

            $query->whereNotNull("fop_agreement_tracking->{$step}->date");
        }
    }

    private function financialTotals($query): array
    {
        $rows = $query->get(['agreement_eoi_data']);
        $total = ['investment' => 0.0, 'own' => 0.0, 'loan' => 0.0, 'grant' => 0.0];
        foreach ($rows as $row) {
            $total['investment'] += (float) data_get($row->agreement_eoi_data, 'investment.total', 0);
            foreach (['own', 'loan', 'grant'] as $field) {
                $total[$field] += (float) data_get($row->agreement_eoi_data, "investment.{$field}", 0);
            }
        }

        return ['financials' => $total];
    }

    private function periodSummary($query): array
    {
        return [
            'years' => (clone $query)
                ->select('eoi_year', DB::raw('count(*) as total'))
                ->whereNotNull('eoi_year')
                ->groupBy('eoi_year')
                ->orderByDesc('eoi_year')
                ->get(),
            'calls' => (clone $query)
                ->select('eoi_year', 'eoi_call_number', DB::raw('count(*) as total'))
                ->whereNotNull('eoi_year')
                ->groupBy('eoi_year', 'eoi_call_number')
                ->orderByDesc('eoi_year')
                ->orderBy('eoi_call_number')
                ->get(),
        ];
    }

    private function geographicSummary($query): array
    {
        $group = fn (string $field) => (clone $query)->select($field.' as name', DB::raw('count(*) as total'))->whereNotNull($field)->where($field, '<>', '')->groupBy($field)->orderByDesc('total')->get();

        return ['provinces' => $group('province'), 'districts' => $group('district'), 'sectors' => $group('sector')];
    }

    private function provinceCounts()
    {
        $configuredProvinces = array_keys(config('admin_divisions.provinces', []));
        $counts = ProductivePartnershipEoi::query()
            ->select('province', DB::raw('count(*) as total'))
            ->whereNotNull('province')
            ->groupBy('province')
            ->pluck('total', 'province');

        $normalizedCounts = $counts->reduce(function (array $carry, int $total, string $province) {
            $key = $this->normalizeProvinceName($province);
            $carry[$key] = ($carry[$key] ?? 0) + $total;

            return $carry;
        }, []);

        return collect($configuredProvinces)
            ->mapWithKeys(fn (string $province) => [
                $province => $normalizedCounts[$this->normalizeProvinceName($province)] ?? 0,
            ]);
    }

    private function normalizeProvinceName(string $province): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($province));
    }

    private function payloadFromImportRow(array $headers, array $row): array
    {
        $payload = [];

        foreach ($headers as $index => $field) {
            if (! $field) {
                continue;
            }

            $payload[$field] = trim((string) ($row[$index] ?? ''));
        }

        foreach (['registration_date', 'initial_screening_date'] as $field) {
            $payload[$field] = $this->normalizeDate($payload[$field] ?? null);
        }

        $payload['submission_time'] = $this->normalizeDateTime($payload['submission_time'] ?? null);
        $payload['number_of_members'] = $this->integer($payload['number_of_members'] ?? null);
        $payload['proposed_total_investment'] = $this->money($payload['proposed_total_investment'] ?? 0);
        $payload['expected_grant_irdcrp'] = $this->money($payload['expected_grant_irdcrp'] ?? 0);

        return array_filter($payload, fn ($value) => $value !== '' && $value !== null);
    }

    private function fieldForHeader(string $header): ?string
    {
        $normalized = preg_replace('/[^a-z0-9_]+/', '', strtolower($header));

        return match (true) {
            str_contains($normalized, 'eoinumber') => 'eoi_number',
            str_contains($normalized, 'nameoftheorganization') || str_contains($normalized, 'organizationname') => 'organization_name',
            str_contains($normalized, 'numberofmembers') => 'number_of_members',
            str_contains($normalized, 'legalstatus') => 'legal_status',
            str_contains($normalized, 'placeofregistration') => 'place_of_registration',
            str_contains($normalized, 'registrationnumber') => 'registration_number',
            str_contains($normalized, 'registrationdate') => 'registration_date',
            str_contains($normalized, 'nameofthecontactperson') || str_contains($normalized, 'contactpersonname') => 'contact_person_name',
            str_contains($normalized, 'designationofthecontactperson') || str_contains($normalized, 'contactpersondesignation') => 'contact_person_designation',
            str_contains($normalized, 'telephonenumberofthecontactperson') || str_contains($normalized, 'contactpersontelephone') => 'contact_person_telephone',
            str_contains($normalized, 'registeredaddressoftheorganization') => 'organization_registered_address',
            str_contains($normalized, 'emailaddressofthecontactperson') || str_contains($normalized, 'contactpersonemail') => 'contact_person_email',
            str_contains($normalized, 'proposedbusinesslocationaddress') => 'proposed_business_location_address',
            str_contains($normalized, 'province') => 'province',
            str_contains($normalized, 'district') && ! str_contains($normalized, 'secretariat') => 'district',
            str_contains($normalized, 'gndivision') || $normalized === 'gnd' => 'gn_division',
            str_contains($normalized, 'ascentre') || str_contains($normalized, 'agrarianservice') || $normalized === 'asc' => 'as_centre',
            str_contains($normalized, 'divisional_secretariat_ds_division') || str_contains($normalized, 'dsdivision') || str_contains($normalized, 'secretariat') || $normalized === 'dsd' => 'ds_division',
            str_contains($normalized, 'titleofthebusinessproposal') || str_contains($normalized, 'businessproposaltitle') => 'business_proposal_title',
            str_contains($normalized, 'sector') => 'sector',
            str_contains($normalized, 'proposedtotalinvestment') => 'proposed_total_investment',
            str_contains($normalized, 'expectedgrant') || str_contains($normalized, 'irdcrp') => 'expected_grant_irdcrp',
            str_contains($normalized, 'completenessofapplication') || str_contains($normalized, 'mandatoryrequirement') => 'completeness_mandatory_requirement',
            str_contains($normalized, 'statusafterinitialdeskreview') || str_contains($normalized, 'deskreview') => 'initial_desk_review_status',
            str_contains($normalized, 'dateofinitialscreening') || str_contains($normalized, 'initialscreeningdate') => 'initial_screening_date',
            $normalized === '_id' || $normalized === 'id' => 'kobo_id',
            $normalized === '_uuid' || $normalized === 'uuid' => 'kobo_uuid',
            str_contains($normalized, 'submission_time') || str_contains($normalized, 'submissiontime') => 'submission_time',
            str_contains($normalized, 'validation_status') || str_contains($normalized, 'validationstatus') => 'validation_status',
            str_contains($normalized, 'notes') => 'notes',
            $normalized === '_status' || $normalized === 'status' => 'status',
            default => null,
        };
    }

    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return [];
        }

        $sharedStrings = $this->readSharedStrings($zip);
        $workbook = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        $namespaces = $workbook->getNamespaces(true);
        $sheet = $workbook->sheets->sheet[0];
        $relationshipId = (string) $sheet->attributes($namespaces['r'])['id'];
        $relationships = simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
        $target = 'worksheets/sheet1.xml';

        foreach ($relationships->Relationship as $relationship) {
            if ((string) $relationship['Id'] === $relationshipId) {
                $target = (string) $relationship['Target'];
            }
        }

        $sheetXml = simplexml_load_string($zip->getFromName('xl/'.$target));
        $rows = [];

        foreach ($sheetXml->sheetData->row as $row) {
            $values = [];

            foreach ($row->c as $cell) {
                $reference = (string) $cell['r'];
                $columnIndex = $this->columnIndex($reference);
                $values[$columnIndex] = $this->cellValue($cell, $sharedStrings);
            }

            if ($values) {
                $max = max(array_keys($values));
                $filled = [];

                for ($index = 0; $index <= $max; $index++) {
                    $filled[] = $values[$index] ?? '';
                }

                $rows[] = $filled;
            }
        }

        $zip->close();

        return $rows;
    }

    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if (! $xml) {
            return [];
        }

        $sharedStrings = [];
        $strings = simplexml_load_string($xml);

        foreach ($strings->si as $item) {
            if (isset($item->t)) {
                $sharedStrings[] = trim((string) $item->t);

                continue;
            }

            $text = '';

            foreach ($item->r as $run) {
                $text .= (string) $run->t;
            }

            $sharedStrings[] = trim($text);
        }

        return $sharedStrings;
    }

    private function cellValue(\SimpleXMLElement $cell, array $sharedStrings): string
    {
        $type = (string) $cell['t'];
        $value = (string) $cell->v;

        if ($type === 's') {
            return $sharedStrings[(int) $value] ?? '';
        }

        if ($type === 'inlineStr') {
            if (isset($cell->is->t)) {
                return (string) $cell->is->t;
            }

            $text = '';

            foreach ($cell->is->r as $run) {
                $text .= (string) $run->t;
            }

            return $text;
        }

        return $value;
    }

    private function columnIndex(string $reference): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($reference));
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = ($index * 26) + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function normalizeDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (is_numeric($value)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeDateTime(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (is_numeric($value)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value)->toDateTimeString();
        }

        try {
            return Carbon::parse($value)->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function money(string|int|float|null $value): float
    {
        return (float) preg_replace('/[^0-9.]/', '', (string) $value);
    }

    private function integer(string|int|null $value): ?int
    {
        $value = preg_replace('/[^0-9]/', '', (string) $value);

        return $value === '' ? null : (int) $value;
    }

    private function storeUploads(Request $request, string $field, string $directory): array
    {
        if (! $request->hasFile($field)) {
            return [];
        }

        return collect($request->file($field))
            ->map(fn ($file) => $file->store($directory, 'public'))
            ->all();
    }

    private function makeXlsx(array $rows): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'irdcrp-xlsx-');
        $zip = new ZipArchive;
        $zip->open($tempFile, ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="Received All EOI" sheetId="1" r:id="rId1"/></sheets>
</workbook>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>
<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>
<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>
</styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml($rows));
        $zip->close();

        $contents = file_get_contents($tempFile);
        unlink($tempFile);

        return $contents;
    }

    private function sheetXml(array $rows): string
    {
        $sheetRows = '';

        foreach ($rows as $rowIndex => $row) {
            $cellXml = '';

            foreach (array_values($row) as $columnIndex => $value) {
                $reference = $this->columnName($columnIndex + 1).($rowIndex + 1);
                $style = $rowIndex === 0 ? ' s="1"' : '';
                $cellXml .= '<c r="'.$reference.'" t="inlineStr"'.$style.'><is><t>'.htmlspecialchars((string) $value, ENT_XML1).'</t></is></c>';
            }

            $sheetRows .= '<row r="'.($rowIndex + 1).'">'.$cellXml.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<sheetViews><sheetView workbookViewId="0"/></sheetViews>
<sheetFormatPr defaultRowHeight="15"/>
<sheetData>'.$sheetRows.'</sheetData>
</worksheet>';
    }

    private function columnName(int $index): string
    {
        $name = '';

        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)).$name;
            $index = intdiv($index, 26);
        }

        return $name;
    }
}
