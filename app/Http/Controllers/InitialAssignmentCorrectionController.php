<?php
namespace App\Http\Controllers;

use App\Http\Requests\InitialAssignmentCorrectionRequest;
use App\Models\StallAssignment;
use App\Services\InitialAssignmentCorrectionService;
use Illuminate\Http\Request;

class InitialAssignmentCorrectionController extends Controller
{
    public function review(Request $request, StallAssignment $assignment, InitialAssignmentCorrectionService $service)
    {
        $this->authorize('assignments.manage');
        $review = $service->preview($request->user(), $assignment);
        return view('assignments.correct-initial', compact('review','assignment'));
    }

    public function apply(InitialAssignmentCorrectionRequest $request, StallAssignment $assignment, InitialAssignmentCorrectionService $service)
    {
        $service->apply($request->user(), $assignment, $request->validated());
        return redirect()->route('contracts.create',['assignment_id'=>$assignment->id])
            ->with('success','Assignment details and approved rental basis updated. The earlier assessment is retained. Review the first lease draft.');
    }
}
