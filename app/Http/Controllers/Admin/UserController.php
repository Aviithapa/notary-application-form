<?php

namespace App\Http\Controllers\Admin;

use App\Filters\UserFilter;
use App\Enums\RoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\ApiResponser;
use App\Http\Requests\User\AdminUserCreateRequest;
use App\Http\Requests\User\UserUpdateRequest;
use App\Mail\AdminCreateUser;
use App\Models\Role;
use App\Models\User;
use App\Repositories\User\UserRepository;
use App\Services\User\UserUpdater;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class UserController extends Controller
{
    protected $userRepository;

    public function __construct(UserRepository $userRepository)
    {
        $this->userRepository = $userRepository;
    }

    /** Filters for the user list: how far an applicant has filled in the application form. */
    public const FORM_FILTERS = ['complete', 'incomplete', 'not_started'];

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));
        $role = $request->query('role');
        $form = in_array($request->query('form'), self::FORM_FILTERS, true) ? $request->query('form') : null;

        $users = User::query()
            ->with(['roles', 'applicantProfile.media', 'latestExamApplication'])
            ->withCount(['qualifications', 'trainings', 'examApplications'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . $search . '%';
                $query->where(fn ($q) => $q->where('username', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhereHas('applicantProfile', fn ($p) => $p->where('name', 'like', $like)
                        ->orWhere('name_np', 'like', $like)
                        ->orWhere('citizenship_number', 'like', $like)
                        ->orWhere('phone', 'like', $like)));
            })
            ->when($role, fn ($query) => $query->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->when($form === 'complete', fn ($query) => $query->has('applicantProfile')->has('qualifications'))
            ->when($form === 'incomplete', fn ($query) => $query->has('applicantProfile')->doesntHave('qualifications'))
            ->when($form === 'not_started', fn ($query) => $query->doesntHave('applicantProfile')
                ->whereHas('roles', fn ($r) => $r->where('name', RoleEnum::APPLICANT)))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.pages.user.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(),
            'search' => $search,
            'role' => $role,
            'form' => $form,
        ]);
    }

    public function create()
    {
        $roles = Role::all();
        return view('admin.pages.user.create', compact('roles'));
    }

    public function store(AdminUserCreateRequest $request)
    {
        $data = $request->all();
        try {
            $data['token'] = str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
            $role = Role::where('name', $data['role'])->first();
            $data['reference'] = $data['password'];
            $data['password'] = bcrypt($data['password']);
            $data['phone_number'] = $data['token'];
            $user = $this->userRepository->store($data);
            if ($user == false) {
                session()->flash('danger', 'Oops! Something went wrong.');
                return redirect()->back()->withInput();
            }
            $user->roles()->attach($role);
            // Mail::to($user->email)->send(new AdminCreateUser($user));
            session()->flash('success', 'Account has been created successfully.');
            return redirect()->route('user.index');
        } catch (Exception $e) {
            session()->flash('danger', 'Oops! Something went wrong.');
            return redirect()->back()->withInput();
        }
    }

    public function edit($id)
    {
        $user = $this->userRepository->findOrFail($id);
        $roles = Role::all();
        return view('admin.pages.user.edit', compact('user', 'roles'));
    }

    /** Everything about one user: account, application form, applications and payment vouchers. */
    public function show(User $user)
    {
        $user->loadApplicationForm()->load([
            'roles',
            'examApplications' => fn ($query) => $query->with(['exam.service', 'media'])->latest('id'),
        ]);

        return view('admin.pages.user.show', [
            'user' => $user,
            'progress' => $user->applicationProgress(),
        ]);
    }

    public function destroy(UserUpdater $userUpdater, $id)
    {
        return $userUpdater->delete($id);
    }

    public function update(UserUpdateRequest $userUpdateRequest, $id)
    {
        $data = $userUpdateRequest->all();
        if (isset($data['password'])) {
            $data['password'] = bcrypt($data['password']);
        }
        // dd($data);

        try {
            $role = Role::where('name', $data['role'])->first();
            $user = $this->userRepository->update($id, $data);
            $users = $this->userRepository->findOrFail($id);
            if ($user == false) {
                session()->flash('danger', 'Oops! Something went wrong.');
                return redirect()->back()->withInput();
            }
            $users->roles()->sync([$role->id]);
            session()->flash('success', 'Account has been updated successfully.');
            return redirect()->route('user.index');
        } catch (Exception $e) {
            session()->flash('danger', 'Oops! Something went wrong.');
            return redirect()->back()->withInput();
        }
    }
}
