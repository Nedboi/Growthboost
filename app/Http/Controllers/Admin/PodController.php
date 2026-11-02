<?php namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\CommunityMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PodController extends Controller
{
    public function index(Request $request): View
    {
        $pods = Community::withCount(['members', 'posts'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('search').'%')->orWhere('description', 'like', '%'.$request->input('search').'%')))
            ->latest()->paginate(20)->appends($request->all());
        return view('admin.pods.index', ['title' => translate('POD Management'), 'breadcrumbs' => ['Home' => 'admin.home', 'PODs' => null], 'pods' => $pods]);
    }
    public function create(): View
    {
        return view('admin.pods.form', ['title' => translate('Create POD'), 'breadcrumbs' => ['Home' => 'admin.home', 'PODs' => 'admin.pods.index', 'Create' => null], 'pod' => new Community()]);
    }
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'slug' => 'nullable|string|max:255|unique:communities,slug',
            'description' => 'nullable|string', 'status' => 'required|in:active,suspended,archived',
            'visibility' => 'required|in:public,private,invite_only', 'join_policy' => 'required|in:open,approval,invitation',
            'member_limit' => 'nullable|integer|min:1',
        ]);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']).'-'.uniqid();
        $data['tenant_id'] = $request->user('admin')?->tenant_id ?? Community::query()->value('tenant_id') ?? 1;
        $data['created_by'] = null;
        $data['is_public'] = ($data['visibility'] ?? 'public') === 'public';
        $data['requires_approval'] = ($data['join_policy'] ?? 'open') === 'approval';
        Community::create($data);
        return redirect()->route('admin.pods.index')->with('success', translate('POD created successfully.'));
    }
    public function edit(Community $pod): View
    {
        $pod->loadCount(['members', 'posts']);
        return view('admin.pods.form', ['title' => translate('Edit POD'), 'breadcrumbs' => ['Home' => 'admin.home', 'PODs' => 'admin.pods.index', 'Edit' => null], 'pod' => $pod]);
    }
    public function update(Request $request, Community $pod): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'slug' => 'nullable|string|max:255|unique:communities,slug,'.$pod->id,
            'description' => 'nullable|string', 'status' => 'required|in:active,suspended,archived',
            'visibility' => 'required|in:public,private,invite_only', 'join_policy' => 'required|in:open,approval,invitation',
            'member_limit' => 'nullable|integer|min:1',
        ]);
        $data['is_public'] = ($data['visibility'] ?? 'public') === 'public';
        $data['requires_approval'] = ($data['join_policy'] ?? 'open') === 'approval';
        $pod->update($data);
        return redirect()->route('admin.pods.index')->with('success', translate('POD updated successfully.'));
    }
    public function show(Community $pod): View
    {
        $pod->load(['members.user', 'posts' => fn ($q) => $q->latest()->take(20)]);
        return view('admin.pods.show', ['title' => $pod->name, 'breadcrumbs' => ['Home' => 'admin.home', 'PODs' => 'admin.pods.index', $pod->name => null], 'pod' => $pod]);
    }
    public function approveMember(Community $pod, CommunityMember $member): RedirectResponse
    {
        abort_unless((int) $member->community_id === (int) $pod->id, 404);
        $member->update(['status' => CommunityMember::STATUS_APPROVED, 'approved_at' => now()]);
        return back()->with('success', translate('Member approved.'));
    }
    public function rejectMember(Community $pod, CommunityMember $member): RedirectResponse
    {
        abort_unless((int) $member->community_id === (int) $pod->id, 404);
        $member->update(['status' => CommunityMember::STATUS_REJECTED]);
        return back()->with('success', translate('Member rejected.'));
    }
    public function removeMember(Community $pod, CommunityMember $member): RedirectResponse
    {
        abort_unless((int) $member->community_id === (int) $pod->id, 404);
        $member->delete();
        return back()->with('success', translate('Member removed. Future notifications stop immediately.'));
    }
    public function updateRole(Request $request, Community $pod, CommunityMember $member): RedirectResponse
    {
        abort_unless((int) $member->community_id === (int) $pod->id, 404);
        $request->validate(['role' => 'required|in:member,moderator,admin']);
        $member->update(['role' => $request->input('role')]);
        return back()->with('success', translate('Role updated.'));
    }
}