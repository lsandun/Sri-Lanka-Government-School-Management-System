<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, watch, computed } from 'vue';
import { debounce } from 'lodash';
import axios from 'axios';

const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');

const props = defineProps({
    students: Object,
    filters: Object,
    trashedCount: { type: Number, default: 0 },
    activeGrades: { type: Array, default: () => [] },
    classBreakdown: { type: Object, default: () => ({}) },
});

const search = ref(props.filters.search || '');

const form = ref({
    grade: props.filters.grade || '',
    class: props.filters.class || '',
    status: props.filters.status || 'Active',
});

watch(search, debounce((val) => {
    router.get(route('students.index'), { ...form.value, search: val }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}, 300));

// Leaver Form
const showLeaverModal = ref(false);
const leaverForm = useForm({
    student_id: null,
    leaving_date: new Date().toISOString().split('T')[0],
    leaving_reason: 'Completed A/L',
});

// 4. Update availableClasses to be a ref instead of computed
const availableClasses = ref([]);

// 5. Function to fetch classes
const fetchClasses = async (grade) => {
    // If no grade selected, fetch ALL classes used in the system
    const gradeParam = grade || 'all';
    // Get current status from form or URL query param (since status might be updated via Link, not just form)
    // Actually, `form.grade` is bound to the select. `status` is usually a tab/link?
    // Let's check props.filters.status as well, as form.status might not be reacting if it's not v-model'd.
    // In Index.vue, status seems to be a filter/tab. Let's rely on props.filters or URL.
    // But `form` is used for filtering. Let's see how status is handled.
    // "Current Students", "Past Pupils", "Trash" are usually links that reload the page with ?status=...
    // If they reload the page, `onMounted` will handle it.
    // If they uses `router.get` (Inertia), the component might not unmount.
    // Let's use `usePage().props.filters.status` or similar if available, or just `form.status`.
    // Wait, the status tabs usually push a new history state.
    // Let's look at the `watch(form)` below. It does `router.get`.
    // So status change -> router.get -> new props -> re-render?
    // If re-render, `onMounted` triggers? No, if component is reused.
    // But `setup` runs again? No.
    // We need to watch `props.filters.status`?
    // Let's check `props` definition.
    // `const props = defineProps({ ..., filters: Object })`.
    // So `props.filters.status` is the source of truth for the current view.
    
    // Let's use the prop value, falling back to 'Active'
    const statusParam = props.filters?.status || 'Active';

    console.log(`Fetching classes for Grade: ${gradeParam}, Status: ${statusParam}`);

    try {
        const response = await axios.get(route('students.classes', {
            grade: gradeParam,
            status: statusParam
        }));
        console.log("Classes fetched:", response.data);
        availableClasses.value = response.data;
    } catch (error) {
        console.error("Failed to fetch classes", error);
        availableClasses.value = [];
    }
};

// 6. Watch for changes in Grade (form) or Status (props)
// We need to watch props.filters because status changes come from navigation, not just form input.
watch(() => [form.value.grade, props.filters?.status], ([newGrade, newStatus], [oldGrade, oldStatus]) => {
    // If Grade changed, reset the Class selection to avoid invalid filters
    if (newGrade !== oldGrade) {
        form.value.class = '';
    }
    fetchClasses(newGrade);
});

// 7. Initial fetch on mount
import { onMounted } from 'vue';
onMounted(() => {
    fetchClasses(form.value.grade);
});

watch(form, (val) => {
    // If Only Grade changed, we already handle it in the specific watcher above.
    // This watcher handles the actual navigation/filtering.
    router.get(route('students.index'), { ...val, search: search.value }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}, { deep: true });

const isTrashed = computed(() => form.value.status === 'trashed');

const deleteStudent = (id) => {
    if (confirm('Move this student to Trash? They can be restored within 30 days.')) {
        router.delete(route('students.destroy', id), {
            preserveScroll: true,
        });
    }
};

const restoreStudent = (id) => {
    router.patch(route('students.restore', id));
};

const forceDeleteStudent = (id) => {
    if (confirm('Permanently delete this student? This cannot be undone.')) {
        router.delete(route('students.force-destroy', id));
    }
};

const openLeaverModal = (student) => {
    leaverForm.student_id = student.id;
    leaverForm.reset('leaving_date', 'leaving_reason');
    leaverForm.leaving_date = new Date().toISOString().split('T')[0];
    showLeaverModal.value = true;
};

const submitLeaverForm = () => {
    leaverForm.patch(route('students.leave', leaverForm.student_id), {
        onSuccess: () => { showLeaverModal.value = false; },
    });
};

const showExportDropdown = ref(false);

const exportPdf = (type) => {
    showExportDropdown.value = false;
    const params = new URLSearchParams({ ...form.value, report_type: type }).toString();
    window.location.href = route('students.pdf') + '?' + params;
};

/** Days remaining before auto-purge */
const daysUntilPurge = (deletedAt) => {
    const deleted = new Date(deletedAt);
    const purgeDate = new Date(deleted);
    purgeDate.setDate(purgeDate.getDate() + 30);
    const diffMs = purgeDate - new Date();
    const diffDays = Math.ceil(diffMs / (1000 * 60 * 60 * 24));
    return diffDays > 0 ? diffDays : 0;
};
</script>

<template>
    <Head title="Students" />
    <AuthenticatedLayout>
        <template #header>Student Management</template>

        <!-- Stats Section -->
        <div v-if="!isTrashed && form.status === 'Active'" class="mb-6 grid grid-cols-1 md:grid-cols-4 gap-4">
            <!-- Total/Filtered Count Card -->
            <div class="bg-gradient-to-br from-[#2c5f2d] to-[#1e4420] text-white rounded-2xl p-4 shadow-lg flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-medium text-green-100 opacity-90">
                        <span v-if="form.grade && form.class">Grade {{ form.grade }} - {{ form.class }}</span>
                        <span v-else-if="form.grade">Grade {{ form.grade }} Total</span>
                        <span v-else>Total Active Students</span>
                    </h3>
                    <p class="text-3xl font-bold mt-1">{{ students.total }}</p>
                </div>
                <div class="bg-white/20 p-2 rounded-xl backdrop-blur-sm">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                </div>
            </div>

            <!-- Class Breakdown (Only visible when Grade is selected but Class is NOT) -->
            <div v-if="form.grade && !form.class && Object.keys(classBreakdown).length > 0" class="col-span-1 md:col-span-3 bg-white border border-gray-100 rounded-2xl p-4 shadow-sm flex flex-col justify-center">
                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wide mb-3">Class Breakdown</h3>
                <div class="flex flex-wrap gap-2 text-[10px] md:text-sm">
                    <div v-for="(count, className) in classBreakdown" :key="className" class="flex items-center bg-gray-50 rounded-lg px-3 py-1.5 border border-gray-100 group hover:border-green-200 transition-colors">
                        <div class="h-8 w-8 rounded-full bg-green-100 text-[#2c5f2d] flex items-center justify-center font-bold mr-2 text-xs">
                            {{ className.replace(form.grade + '-', '').replace(form.grade, '') }}
                        </div>
                        <div class="flex flex-col">
                            <span class="text-xs text-gray-400 font-medium">Class {{ className.replace(form.grade + '-', '') }}</span>
                            <span class="font-bold text-gray-800">{{ count }} <span class="text-[10px] font-normal text-gray-400">students</span></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                 <h1 class="text-3xl font-bold text-gray-900">All Students</h1>
                 <p class="text-sm text-gray-500 mt-1">Manage your school's student directory</p>

                 <!-- Status Tabs -->
                 <div class="mt-4 flex bg-gray-100 p-1 rounded-lg w-fit">
                    <button
                        @click="form.status = 'Active'"
                        :class="['px-4 py-1.5 text-sm font-bold rounded-md transition-all', form.status === 'Active' ? 'bg-white text-[#2c5f2d] shadow-sm' : 'text-gray-500 hover:text-gray-700']"
                    >Current Students</button>
                    <button
                        @click="form.status = 'Left'"
                        :class="['px-4 py-1.5 text-sm font-bold rounded-md transition-all', form.status === 'Left' ? 'bg-white text-red-600 shadow-sm' : 'text-gray-500 hover:text-gray-700']"
                    >Past Pupils</button>
                    <button
                        v-if="isAdmin"
                        @click="form.status = 'trashed'"
                        :class="['px-4 py-1.5 text-sm font-bold rounded-md transition-all relative', form.status === 'trashed' ? 'bg-white text-amber-700 shadow-sm' : 'text-gray-500 hover:text-gray-700']"
                    >
                        Trash
                        <span v-if="trashedCount > 0" class="ml-1 inline-flex items-center justify-center w-5 h-5 text-xs font-bold bg-amber-100 text-amber-700 rounded-full">{{ trashedCount }}</span>
                    </button>
                 </div>
            </div>

            <div class="flex items-center gap-2">
                <div class="relative">
                    <input v-model="search" type="text" placeholder="Search by name, index, guardian..." class="pl-10 pr-4 py-2 border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] rounded-xl shadow-sm text-sm w-64 transition-all">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <svg class="h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </div>
                </div>

                <select v-if="!isTrashed" v-model="form.grade" class="border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] rounded-md shadow-sm text-sm p-2 w-32">
                    <option value="">All Grades</option>
                    <option v-for="grade in activeGrades" :key="grade" :value="grade">Grade {{ grade }}</option>
                </select>

                <select v-if="!isTrashed" v-model="form.class" class="border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] rounded-md shadow-sm text-sm p-2 w-40">
                    <option value="">All Classes</option>
                    <option v-for="opt in availableClasses" :key="opt" :value="opt">{{ opt }}</option>
                </select>

                <!-- Export Dropdown (hide in trash view) -->
                <div v-if="!isTrashed" class="relative">
                    <button @click="showExportDropdown = !showExportDropdown" class="inline-flex items-center px-4 py-2 bg-red-600 border border-transparent rounded-xl font-bold text-sm text-white uppercase tracking-wide hover:bg-red-700 shadow-lg transition-all">
                        <svg class="w-5 h-5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        Reports
                        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </button>
                    <div v-if="showExportDropdown" class="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-xl z-50 border border-gray-100 overflow-hidden">
                        <div class="py-1">
                            <button @click="exportPdf('class_list')" class="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 flex items-center group"><span class="w-2 h-2 rounded-full bg-green-500 mr-2 group-hover:scale-125 transition-transform"></span>Class Name List</button>
                            <button @click="exportPdf('student_signature')" class="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 flex items-center group"><span class="w-2 h-2 rounded-full bg-blue-500 mr-2 group-hover:scale-125 transition-transform"></span>Attendance Sheet</button>
                            <button @click="exportPdf('parent_signature')" class="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 flex items-center group"><span class="w-2 h-2 rounded-full bg-orange-500 mr-2 group-hover:scale-125 transition-transform"></span>Parent Meeting Sheet</button>
                        </div>
                    </div>
                </div>
                <div v-if="showExportDropdown" @click="showExportDropdown = false" class="fixed inset-0 z-40"></div>

                <Link v-if="form.status === 'Active' && isAdmin" :href="route('students.create')" class="inline-flex items-center px-5 py-2.5 bg-[#2c5f2d] border border-transparent rounded-xl font-bold text-sm text-white uppercase tracking-wide hover:bg-[#1e4420] shadow-lg hover:shadow-xl transition-all duration-200 transform hover:-translate-y-0.5">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                    New Student
                </Link>
            </div>
        </div>

        <!-- Trash info banner -->
        <div v-if="isTrashed" class="mb-4 p-4 bg-amber-50 border border-amber-200 rounded-xl flex items-start gap-3">
            <svg class="w-5 h-5 text-amber-600 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <div>
                <p class="text-sm font-bold text-amber-800">Trash - Deleted Students</p>
                <p class="text-xs text-amber-600 mt-0.5">These records are automatically and permanently deleted after 30 days. You can restore them before that deadline.</p>
            </div>
        </div>

        <div class="bg-white overflow-hidden shadow-xl sm:rounded-2xl border border-gray-100">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100">
                    <thead class="bg-gray-50/50">
                        <tr>
                            <th scope="col" class="px-8 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Photo</th>
                            <th scope="col" class="px-6 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Index No</th>
                            <th scope="col" class="px-6 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Full Name</th>
                            <th scope="col" class="px-6 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Grade/Class</th>
                            <th v-if="isTrashed" scope="col" class="px-6 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Deleted</th>
                            <th scope="col" class="px-6 py-5 text-right text-xs font-bold text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-100">
                        <tr v-for="student in students.data" :key="student.id" class="hover:bg-green-50/50 transition-colors duration-200 group" :class="{ 'opacity-70': isTrashed }">
                            <td class="px-8 py-4 whitespace-nowrap">
                                <div class="flex-shrink-0 h-12 w-12">
                                    <img v-if="student.photo_path" :src="student.photo_path.startsWith('storage') ? '/' + student.photo_path : '/storage/' + student.photo_path" class="h-10 w-10 rounded-full object-cover border border-gray-200" alt="" />
                                    <div v-else class="h-12 w-12 rounded-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center text-gray-500 font-bold border-2 border-white shadow-sm text-lg">
                                        {{ student.full_name?.charAt(0) }}
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-sm font-bold text-gray-900 bg-gray-100 px-2 py-1 rounded-md">{{ student.index_number }}</span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <Link v-if="!isTrashed" :href="route('students.show', student.id)" class="text-sm font-bold text-gray-900 hover:text-[#2c5f2d] transition-colors">{{ student.full_name }}</Link>
                                <span v-else class="text-sm font-bold text-gray-700">{{ student.full_name }}</span>
                                <div class="text-xs text-gray-500">{{ student.email }}</div>
                                <div v-if="student.status === 'Left' && !isTrashed" class="text-xs text-red-500 mt-1">Left: {{ student.leaving_date }} ({{ student.leaving_reason }})</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-bold rounded-full bg-green-100 text-[#2c5f2d] border border-green-200">
                                    {{ student.grade }} - {{ student.class }}
                                </span>
                            </td>
                            <!-- Deleted at + auto-purge countdown -->
                            <td v-if="isTrashed" class="px-6 py-4 whitespace-nowrap">
                                <p class="text-xs text-gray-600">{{ new Date(student.deleted_at).toLocaleDateString() }}</p>
                                <p class="text-xs font-bold" :class="daysUntilPurge(student.deleted_at) <= 3 ? 'text-red-600' : 'text-amber-600'">
                                    Auto-delete in {{ daysUntilPurge(student.deleted_at) }} day(s)
                                </p>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex items-center justify-end">
                                    <!-- Normal (non-trashed) actions -->
                                    <template v-if="!isTrashed">
                                        <Link :href="route('students.show', student.id)" class="text-[#2c5f2d] hover:text-green-800 mr-2 p-2 rounded-full hover:bg-green-50 transition-colors" title="View Details">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </Link>
                                        <button v-if="student.status === 'Active' && isAdmin" @click="openLeaverModal(student)" class="text-amber-500 hover:text-amber-700 mr-3 transition-colors p-2 rounded-full hover:bg-amber-50" title="Mark as School Leaver">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7a4 4 0 11-8 0 4 4 0 018 0zM9 14a6 6 0 00-6 2.197V19h6m4 3h6m0 0l-3-3m3 3l-3 3"></path></svg>
                                        </button>
                                        <Link v-if="isAdmin" :href="route('students.edit', student.id)" class="text-indigo-600 hover:text-indigo-900 mr-3 transition-colors p-2 rounded-full hover:bg-indigo-50" title="Edit Student">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                        </Link>
                                        <button v-if="isAdmin" @click="deleteStudent(student.id)" class="text-red-400 hover:text-red-600 transition-colors p-2 rounded-full hover:bg-red-50" title="Move to Trash">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </button>
                                    </template>
                                    <!-- Trashed record actions: Restore / Permanently Delete -->
                                    <template v-else>
                                        <button @click="restoreStudent(student.id)" class="text-green-600 hover:text-green-800 mr-2 p-2 rounded-full hover:bg-green-50 transition-colors" title="Restore">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-4 0a1 1 0 01-1-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 01-1 1m-2 0h2"/></svg>
                                        </button>
                                        <button @click="forceDeleteStudent(student.id)" class="text-red-500 hover:text-red-700 p-2 rounded-full hover:bg-red-50 transition-colors" title="Permanently Delete">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        </button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="students.data.length === 0">
                            <td :colspan="isTrashed ? 6 : 5" class="px-6 py-16 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="h-16 w-16 bg-green-50 rounded-full flex items-center justify-center mb-4">
                                        <svg class="h-8 w-8 text-[#2c5f2d]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                        </svg>
                                    </div>
                                    <h3 class="text-lg font-medium text-gray-900">{{ isTrashed ? 'Trash is empty' : 'No students yet' }}</h3>
                                    <p class="mt-1 text-sm text-gray-500 max-w-sm">
                                        {{ isTrashed ? 'Deleted students will appear here for 30 days before being permanently removed.' : `There are no ${form.status === 'Active' ? 'current students' : 'past pupils'} matching your criteria.` }}
                                    </p>
                                    <div class="mt-6" v-if="form.status === 'Active'">
                                        <Link :href="route('students.create')" class="px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-[#2c5f2d] hover:bg-[#1e4420]">Add Student</Link>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="students.links.length > 3" class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex justify-center">
                <template v-for="(link, k) in students.links" :key="k">
                    <div v-if="link.url === null" class="mr-1 mb-1 px-3 py-2 text-sm text-gray-400 border rounded-lg opacity-50">{{ link.label.replace('&laquo;', '').replace('&raquo;', '') }}</div>
                    <Link v-else :class="{ 'bg-[#2c5f2d] text-white border-[#2c5f2d] font-bold shadow-md': link.active, 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50 hover:text-[#2c5f2d]': !link.active }" class="mr-1 mb-1 px-3 py-2 text-sm border rounded-lg focus:outline-none transition-all duration-200" :href="link.url" v-html="link.label" />
                </template>
            </div>
        </div>

        <!-- Leaver Modal -->
        <div v-if="showLeaverModal" class="fixed inset-0 z-[100] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm" @click="showLeaverModal = false"></div>
            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg border border-gray-200">
                    <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                        <div class="sm:flex sm:items-start">
                            <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-amber-100 sm:mx-0 sm:h-10 sm:w-10">
                                <svg class="h-6 w-6 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                            </div>
                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                                <h3 class="text-lg leading-6 font-bold text-gray-900">Mark Student as Leaver</h3>
                                <div class="mt-2">
                                    <p class="text-sm text-gray-500">This will move the student to "Past Pupils". Provide the reason and date.</p>
                                    <div class="mt-4 space-y-4">
                                        <div>
                                            <label class="block text-sm font-bold text-gray-700">Leaving Date</label>
                                            <input type="date" v-model="leaverForm.leaving_date" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d] sm:text-sm">
                                            <p v-if="leaverForm.errors.leaving_date" class="text-red-500 text-xs mt-1">{{ leaverForm.errors.leaving_date }}</p>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-bold text-gray-700">Reason</label>
                                            <select v-model="leaverForm.leaving_reason" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-[#2c5f2d] focus:border-[#2c5f2d] sm:text-sm">
                                                <option value="Completed A/L">Completed A/L</option>
                                                <option value="Completed O/L">Completed O/L</option>
                                                <option value="Transfer to another School">Transfer to another School</option>
                                                <option value="Dropped Out">Dropped Out</option>
                                                <option value="Other">Other</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse border-t border-gray-100">
                        <button type="button" @click="submitLeaverForm" :disabled="leaverForm.processing" class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-amber-600 text-base font-bold text-white hover:bg-amber-700 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50 transition-colors">
                            {{ leaverForm.processing ? 'Processing...' : 'Confirm Leaver' }}
                        </button>
                        <button type="button" @click="showLeaverModal = false" class="mt-3 w-full inline-flex justify-center rounded-lg border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm transition-colors">Cancel</button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
