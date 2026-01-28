<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, watch, computed } from 'vue';
import { debounce } from 'lodash';

const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');

const props = defineProps({
    teachers: Object,
    filters: Object,
});

const search = ref(props.filters.search || '');

watch(search, debounce((val) => {
    router.get(route('teachers.index'), { search: val }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}, 300));

const deleteTeacher = (id) => {
    if (confirm('Are you sure you want to delete this teacher? This action cannot be undone.')) {
        router.delete(route('teachers.destroy', id));
    }
};

const getDesignationBadgeClass = (designation) => {
    const classes = {
        'Principal': 'bg-purple-100 text-purple-800 border-purple-200',
        'Vice Principal': 'bg-indigo-100 text-indigo-800 border-indigo-200',
        'Sectional Head': 'bg-amber-100 text-amber-800 border-amber-200',
        'Teacher': 'bg-green-100 text-[#2c5f2d] border-green-200',
        'Non-Academic': 'bg-gray-100 text-gray-800 border-gray-200',
    };
    return classes[designation] || 'bg-blue-100 text-blue-800 border-blue-200';
};

// Print Options Modal
const showPrintModal = ref(false);
const reportType = ref('list');
const availableColumns = [
    { id: 'employee_id', label: 'Employee ID', checked: true },
    { id: 'emp_number', label: 'Emp Number (Official)', checked: false },
    { id: 'full_name', label: 'Full Name', checked: true },
    { id: 'nic', label: 'NIC', checked: false },
    { id: 'designation', label: 'Designation', checked: true },
    { id: 'service_grade', label: 'Service Grade', checked: true },
    { id: 'phone', label: 'Phone', checked: false },
    { id: 'email', label: 'Email', checked: false },
    { id: 'dob', label: 'Date of Birth', checked: false },
    { id: 'appointment_date', label: 'Appointment Date', checked: true },
    { id: 'date_joined_school', label: 'Date Joined School', checked: false },
    { id: 'epf_no', label: 'EPF Number', checked: false },
    { id: 'pension_no', label: 'Pension Number', checked: false },
    { id: 'subject', label: 'Subjects', checked: true },
    { id: 'gender', label: 'Gender', checked: false },
];
const selectedColumns = ref(availableColumns.filter(c => c.checked).map(c => c.id));

const toggleColumn = (colId) => {
    const idx = selectedColumns.value.indexOf(colId);
    if (idx > -1) {
        selectedColumns.value.splice(idx, 1);
    } else {
        selectedColumns.value.push(colId);
    }
};

const generatePdf = () => {
    const params = new URLSearchParams({
        columns: selectedColumns.value.join(','),
        report_type: reportType.value
    }).toString();
    window.open(route('teachers.pdf') + '?' + params, '_blank');
    showPrintModal.value = false;
};

const selectAllColumns = () => {
    selectedColumns.value = availableColumns.map(c => c.id);
};

const clearAllColumns = () => {
    selectedColumns.value = ['full_name']; // Keep at least full name
};
</script>

<template>
    <Head title="Teachers Directory" />

    <AuthenticatedLayout>
        <template #header>
            Staff Directory
        </template>

        <div class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            <!-- Breadcrumb -->
            <nav class="flex mb-4" aria-label="Breadcrumb">
                <ol class="flex items-center space-x-2">
                    <li><Link :href="route('dashboard')" class="text-gray-400 hover:text-[#2c5f2d] transition-colors">Dashboard</Link></li>
                    <li><span class="text-gray-300">/</span></li>
                    <li><span class="text-gray-600 font-medium">Teachers</span></li>
                </ol>
            </nav>

            <!-- Header & Actions -->
            <div class="mb-8 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-bold text-gray-900 tracking-tight">Teachers & Staff</h1>
                    <p class="text-gray-500 mt-1">Manage official details, assignments, and profiles.</p>
                </div>

                <div class="flex items-center gap-3">
                    <div class="relative">
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search by name, ID, NIC..."
                            class="pl-10 pr-4 py-2.5 border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] rounded-xl shadow-sm text-sm w-64 transition-all"
                        >
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </div>
                    </div>

                    <button
                        @click="showPrintModal = true"
                        class="inline-flex items-center px-4 py-2.5 bg-red-600 border border-transparent rounded-xl font-bold text-sm text-white uppercase tracking-wide hover:bg-red-700 active:bg-red-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 shadow-lg hover:shadow-xl transition-all duration-200 transform hover:-translate-y-0.5"
                    >
                        <svg class="w-5 h-5 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                        Print PDF
                    </button>

                    <Link
                        v-if="isAdmin"
                        :href="route('teachers.create')"
                        class="inline-flex items-center px-5 py-2.5 bg-[#2c5f2d] border border-transparent rounded-xl font-bold text-sm text-white uppercase tracking-wide hover:bg-[#1e4420] active:bg-[#163318] focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#2c5f2d] shadow-lg hover:shadow-xl transition-all duration-200 transform hover:-translate-y-0.5"
                    >
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                        Add Teacher
                    </Link>
                </div>
            </div>

            <!-- Teachers List Card -->
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-2xl border border-gray-100">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100">
                        <thead class="bg-gray-50/80 backdrop-blur-sm">
                            <tr>
                                <th scope="col" class="px-8 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Profile</th>
                                <th scope="col" class="px-6 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Employee Info</th>
                                <th scope="col" class="px-6 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Designation</th>
                                <th scope="col" class="px-6 py-5 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Contact</th>
                                <th scope="col" class="px-6 py-5 text-right text-xs font-bold text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <tr v-for="teacher in teachers.data" :key="teacher.id" class="group hover:bg-gray-50/80 transition-all duration-200">
                                <td class="px-8 py-5 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="flex-shrink-0 h-14 w-14 relative">
                                            <img
                                                v-if="teacher.photo_path"
                                                :src="teacher.photo_path.startsWith('storage') ? '/' + teacher.photo_path : '/storage/' + teacher.photo_path"
                                                class="h-14 w-14 rounded-full object-cover border-2 border-white shadow-md group-hover:scale-105 transition-transform duration-300"
                                                alt=""
                                            />
                                            <div v-else class="h-14 w-14 rounded-full bg-gradient-to-br from-[#2c5f2d] to-green-600 flex items-center justify-center text-white font-bold border-2 border-white shadow-md text-xl group-hover:scale-105 transition-transform duration-300">
                                                {{ teacher.full_name.charAt(0) }}
                                            </div>
                                            <!-- Status Dot -->
                                            <div class="absolute bottom-0 right-0 h-3.5 w-3.5 rounded-full border-2 border-white bg-green-500"></div>
                                        </div>
                                        <div class="ml-4">
                                            <Link :href="route('teachers.show', teacher.id)" class="text-sm font-bold text-gray-900 hover:text-[#2c5f2d] transition-colors">{{ teacher.full_name }}</Link>
                                            <div class="text-xs text-gray-400 font-mono mt-0.5">{{ teacher.nic }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap">
                                    <div class="text-sm text-gray-900 font-medium">{{ teacher.employee_id }}</div>
                                    <div v-if="teacher.emp_number" class="text-xs text-gray-500">Emp: {{ teacher.emp_number }}</div>
                                    <div class="text-xs text-gray-500">Joined {{ new Date(teacher.appointment_date).toLocaleDateString() }}</div>
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap">
                                    <span
                                        class="px-3 py-1 inline-flex text-xs leading-5 font-bold rounded-full border shadow-sm"
                                        :class="getDesignationBadgeClass(teacher.designation)"
                                    >
                                        {{ teacher.designation }}
                                    </span>
                                    <div v-if="teacher.subjects && teacher.subjects.length" class="mt-2 flex flex-wrap gap-1">
                                        <span
                                            v-for="sub in teacher.subjects.slice(0, 3)"
                                            :key="sub.id"
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium text-green-700 border border-green-100"
                                            :style="{ backgroundColor: sub.color || '#ecfdf5' }"
                                        >
                                            {{ sub.name }}
                                        </span>
                                        <span v-if="teacher.subjects.length > 3" class="text-[10px] text-gray-400 font-medium self-center">
                                            +{{ teacher.subjects.length - 3 }} more
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap">
                                    <div class="text-sm text-gray-900 flex items-center">
                                        <svg class="w-3.5 h-3.5 mr-1.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                                        {{ teacher.phone }}
                                    </div>
                                    <div v-if="teacher.email" class="text-xs text-gray-500 mt-1 ml-5 flex items-center">
                                        <svg class="w-3 h-3 mr-1 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                        {{ teacher.email }}
                                    </div>
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex items-center justify-end space-x-2">
                                        <Link
                                            :href="route('teachers.show', teacher.id)"
                                            class="text-gray-400 hover:text-[#2c5f2d] p-2 rounded-full hover:bg-green-50 transition-colors"
                                            title="View Profile"
                                        >
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </Link>
                                        <Link
                                            v-if="isAdmin"
                                            :href="route('teachers.edit', teacher.id)"
                                            class="text-gray-400 hover:text-[#2c5f2d] p-2 rounded-full hover:bg-green-50 transition-colors"
                                            title="Edit Details"
                                        >
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                        </Link>
                                        <button
                                            v-if="isAdmin"
                                            @click="deleteTeacher(teacher.id)"
                                            class="text-gray-400 hover:text-red-600 p-2 rounded-full hover:bg-red-50 transition-colors"
                                            title="Remove Teacher"
                                        >
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="teachers.data.length === 0">
                                <td colspan="5" class="px-6 py-24 text-center">
                                    <div class="mx-auto h-24 w-24 bg-gray-50 rounded-full flex items-center justify-center mb-4">
                                        <svg class="h-10 w-10 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                        </svg>
                                    </div>
                                    <h3 class="text-lg font-medium text-gray-900">No teachers found</h3>
                                    <p class="mt-1 text-sm text-gray-500">Get started by onboarding new staff members.</p>
                                    <div class="mt-6">
                                        <Link :href="route('teachers.create')" class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-[#2c5f2d] hover:bg-[#1e4420]">
                                            <svg class="-ml-1 mr-2 h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                                            Add New Teacher
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="teachers.links.length > 3" class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex justify-center">
                    <template v-for="(link, k) in teachers.links" :key="k">
                        <div v-if="link.url === null" class="mr-1 mb-1 px-3 py-2 text-sm text-gray-400 border rounded-lg opacity-50">{{ link.label.replace('&laquo;', '').replace('&raquo;', '') }}</div>
                        <Link v-else :class="{ 'bg-[#2c5f2d] text-white border-[#2c5f2d] font-bold shadow-md': link.active, 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50 hover:text-[#2c5f2d]': !link.active }" class="mr-1 mb-1 px-3 py-2 text-sm border rounded-lg focus:outline-none transition-all duration-200" :href="link.url" v-html="link.label" />
                    </template>
                </div>
            </div>
        </div>

        <!-- Print Options Modal -->
        <div v-if="showPrintModal" class="fixed inset-0 z-[100] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm" @click="showPrintModal = false"></div>

            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg border border-gray-200">
                    <div class="bg-white px-6 pb-4 pt-5">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-bold text-gray-900">Print Options</h3>
                            <button @click="showPrintModal = false" class="text-gray-400 hover:text-gray-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>

                        <!-- Report Type Selection -->
                        <div class="mb-6">
                            <label class="block text-sm font-bold text-gray-700 mb-3">Report Type</label>
                            <div class="flex gap-4">
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" v-model="reportType" value="list" class="w-4 h-4 text-[#2c5f2d] border-gray-300 focus:ring-[#2c5f2d]">
                                    <span class="ml-2 text-sm text-gray-700">Staff Directory</span>
                                </label>
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" v-model="reportType" value="signature" class="w-4 h-4 text-[#2c5f2d] border-gray-300 focus:ring-[#2c5f2d]">
                                    <span class="ml-2 text-sm text-gray-700">Signature Sheet</span>
                                </label>
                            </div>
                        </div>

                        <!-- Column Selection -->
                        <div class="mb-4">
                            <div class="flex items-center justify-between mb-3">
                                <label class="block text-sm font-bold text-gray-700">Select Columns</label>
                                <div class="flex gap-2">
                                    <button @click="selectAllColumns" class="text-xs text-[#2c5f2d] hover:underline">Select All</button>
                                    <span class="text-gray-300">|</span>
                                    <button @click="clearAllColumns" class="text-xs text-gray-500 hover:underline">Clear</button>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2 max-h-60 overflow-y-auto p-2 border border-gray-200 rounded-lg">
                                <label
                                    v-for="col in availableColumns"
                                    :key="col.id"
                                    class="flex items-center p-2 rounded-lg hover:bg-gray-50 cursor-pointer transition-colors"
                                    :class="{ 'bg-green-50 border border-green-200': selectedColumns.includes(col.id) }"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="selectedColumns.includes(col.id)"
                                        @change="toggleColumn(col.id)"
                                        class="w-4 h-4 text-[#2c5f2d] border-gray-300 rounded focus:ring-[#2c5f2d]"
                                    >
                                    <span class="ml-2 text-sm text-gray-700">{{ col.label }}</span>
                                </label>
                            </div>
                            <p class="text-xs text-gray-400 mt-2">{{ selectedColumns.length }} columns selected</p>
                        </div>
                    </div>

                    <div class="bg-gray-50 px-6 py-4 flex justify-end gap-3 border-t border-gray-100">
                        <button
                            @click="showPrintModal = false"
                            class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
                        >
                            Cancel
                        </button>
                        <button
                            @click="generatePdf"
                            :disabled="selectedColumns.length === 0"
                            class="px-4 py-2 text-sm font-bold text-white bg-red-600 rounded-lg hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed flex items-center"
                        >
                            <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                            Generate PDF
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
