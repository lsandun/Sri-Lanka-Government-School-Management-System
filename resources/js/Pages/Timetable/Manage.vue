<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    availableClasses: Array,
    filters: Object,
    allocations: Array,
    entries: Array,
    periodConfig: Object,
});

const selectedGrade = ref(props.filters.grade);
const selectedClass = ref(props.filters.class);

// Filter Logic for Class Selection
const grades = computed(() => {
    // Extract unique grades
    return [...new Set(props.availableClasses.map(c => c.grade))];
});

const classesForGrade = computed(() => {
    if (!selectedGrade.value) return [];
    return props.availableClasses
        .filter(c => c.grade === selectedGrade.value)
        .map(c => c.class);
});

const loadTimetable = () => {
    if (selectedGrade.value && selectedClass.value) {
        router.get(route('timetable.index'), {
            grade: selectedGrade.value,
            class: selectedClass.value
        });
    }
};

// --- Timetable Logic ---
const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
const periods = computed(() => {
    const count = props.periodConfig?.period_count || 8;
    return Array.from({ length: count }, (_, i) => i + 1);
});

// Map entries for easy lookup: "Day-Period" -> Entry
const entryMap = computed(() => {
    const map = {};
    if (props.entries) {
        props.entries.forEach(e => {
            map[`${e.day}-${e.period_number}`] = e;
        });
    }
    return map;
});

const getAllocation = (allocationId) => {
    return props.allocations?.find(a => a.id === allocationId);
};

// --- Modal Logic ---
const isModalOpen = ref(false);
const activeCell = ref(null); // { day, period }

const openModal = (day, period) => {
    activeCell.value = { day, period };
    isModalOpen.value = true;
};

const assignAllocation = (allocationId) => {
    router.post(route('timetable.store'), {
        class_id: `${props.filters.grade}-${props.filters.class}`,
        day: activeCell.value.day,
        period_number: activeCell.value.period,
        allocation_id: allocationId
    }, {
        onSuccess: () => isModalOpen.value = false,
        preserveScroll: true
    });
};

const clearCell = () => {
    assignAllocation(null);
};

</script>

<template>
    <Head title="Timetable Builder" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Timetable Builder</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                
                <!-- Selection Card -->
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6 p-6">
                    <div class="flex gap-4 items-end">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Grade</label>
                            <select v-model="selectedGrade" class="mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm rounded-md">
                                <option :value="null">Select Grade</option>
                                <option v-for="g in grades" :key="g">{{ g }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Class</label>
                            <select v-model="selectedClass" class="mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm rounded-md">
                                <option :value="null">Select Class</option>
                                <option v-for="c in classesForGrade" :key="c">{{ c }}</option>
                            </select>
                        </div>
                        <button 
                            @click="loadTimetable"
                            :disabled="!selectedGrade || !selectedClass"
                            class="px-4 py-2 bg-[#2c5f2d] text-white rounded-md hover:bg-[#1a3b1b] disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            Load Timetable
                        </button>
                    </div>
                </div>

                <!-- Timetable Grid -->
                <div v-if="filters.grade && filters.class" class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">
                        Timetable for Grade {{ filters.grade }}-{{ filters.class }}
                    </h3>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 border">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-20">Period</th>
                                    <th v-for="day in days" :key="day" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        {{ day }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <tr v-for="period in periods" :key="period">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 border-r bg-gray-50">
                                        {{ period }}
                                    </td>
                                    <td 
                                        v-for="day in days" 
                                        :key="day" 
                                        class="px-2 py-2 border-r last:border-r-0 relative group h-24 hover:bg-gray-50 transition-colors cursor-pointer"
                                        @click="openModal(day, period)"
                                    >
                                        <div v-if="entryMap[`${day}-${period}`]" class="h-full w-full rounded p-2 bg-green-50 border border-green-100 flex flex-col justify-center items-center text-center">
                                            <span class="text-sm font-bold text-[#2c5f2d]">
                                                {{ getAllocation(entryMap[`${day}-${period}`].allocation_id)?.subject_name }}
                                            </span>
                                            <span class="text-xs text-gray-600 mt-1">
                                                {{ getAllocation(entryMap[`${day}-${period}`].allocation_id)?.teacher?.full_name }}
                                            </span>
                                        </div>
                                        <div v-else class="h-full w-full flex items-center justify-center text-gray-300 opacity-0 group-hover:opacity-100">
                                            <span class="text-2xl">+</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-else class="text-center py-12 text-gray-500">
                    Please select a Grade and Class to manage the timetable.
                </div>

            </div>
        </div>

        <!-- Allocation Modal -->
        <div v-if="isModalOpen" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" @click="isModalOpen = false"></div>

                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

                <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <div class="sm:flex sm:items-start">
                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                                <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title">
                                    Assign Subject - {{ activeCell.day }} Period {{ activeCell.period }}
                                </h3>
                                <div class="mt-4 grid grid-cols-1 gap-2 max-h-96 overflow-y-auto">
                                    <button 
                                        @click="clearCell"
                                        class="w-full text-left px-4 py-3 rounded-md border border-red-200 bg-red-50 text-red-700 hover:bg-red-100 transition-colors flex justify-between items-center"
                                    >
                                        <span class="font-bold">Clear Period</span>
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    </button>

                                    <button 
                                        v-for="alloc in allocations" 
                                        :key="alloc.id"
                                        @click="assignAllocation(alloc.id)"
                                        class="w-full text-left px-4 py-3 rounded-md border hover:bg-gray-50 transition-colors flex justify-between items-center"
                                        :class="entryMap[`${activeCell.day}-${activeCell.period}`]?.allocation_id === alloc.id ? 'border-green-500 bg-green-50 ring-1 ring-green-500' : 'border-gray-200'"
                                    >
                                        <div>
                                            <div class="font-bold text-gray-800">{{ alloc.subject_name }}</div>
                                            <div class="text-sm text-gray-500">{{ alloc.teacher?.full_name }}</div>
                                        </div>
                                    </button>

                                    <div v-if="allocations.length === 0" class="text-center py-4 text-gray-500 italic">
                                        No subjects allocated to this class yet.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" @click="isModalOpen = false">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
