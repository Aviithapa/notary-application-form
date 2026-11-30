{{-- Sachiv dashboard: applicants per exam and the stage they are at. Needs $exams (ReviewDashboard::examRecord()). --}}
@php
    use App\Models\ExamApplication;

    $number = fn (int $count, string $url) => $count ? '<a href="' . e($url) . '" class="fw-semibold">' . $count . '</a>' : '<span class="text-muted">0</span>';
    $statuses = array_keys(ExamApplication::STATUSES);
@endphp

<div class="card">
    <div class="card-body">
        <h5 class="card-title mb-1">{{ __('Exam-wise applicants') }}</h5>
        <p class="text-muted small mb-3">{{ __('How many applied to each exam and the stage they are at now. Click a number to see the applicants.') }}</p>
        @if ($exams->isEmpty())
            <div class="text-center text-muted py-4">{{ __('No applications here yet.') }}</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 exam-record">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __('Exam') }}</th>
                            <th class="text-center">{{ __('Total applied') }}</th>
                            @foreach ($statuses as $status)
                                <th class="text-center">{{ __(ExamApplication::STATUSES[$status][0]) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($exams as $exam)
                            <tr>
                                <td style="min-width: 180px;">
                                    <a href="{{ route('sachiv.exams.show', $exam) }}" class="fw-semibold">{{ $exam->localized('title') }}</a>
                                    <div class="text-muted small">
                                        {{ $exam->service->localized('name') }}
                                        @if ($exam->exam_date_bs) · {{ $exam->exam_date_bs }} {{ __('B.S.') }} @endif
                                    </div>
                                </td>
                                <td class="text-center fs-5">{!! $number($exam->applications_count, route('sachiv.exams.show', $exam)) !!}</td>
                                @foreach ($statuses as $status)
                                    <td class="text-center">{!! $number($exam->{"{$status}_count"}, route('sachiv.exams.show', [$exam, 'status' => $status])) !!}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($exams->count() > 1)
                        <tfoot class="table-light">
                            <tr>
                                <th>{{ __('Total') }}</th>
                                <th class="text-center fs-5">{{ $exams->sum('applications_count') }}</th>
                                @foreach ($statuses as $status)
                                    <th class="text-center">{{ $exams->sum("{$status}_count") }}</th>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endif
    </div>
</div>

@push('styles')
    <style>
        .exam-record th { font-size: .8rem; vertical-align: middle; }
        .exam-record thead th + th { min-width: 84px; }
    </style>
@endpush
