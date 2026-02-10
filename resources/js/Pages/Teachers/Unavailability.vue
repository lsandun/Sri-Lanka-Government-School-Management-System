<script setup>
import { ref, computed, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import {
    CalendarDaysIcon,
    XMarkIcon,
    TrashIcon,
    CheckIcon,
    ExclamationTriangleIcon,
} from '@heroicons/vue/24/outline';

const props = defineProps({
    teachers: Array,
    auth: Object,
});

// State
const selectedTeacher = ref(null);
const days = ref([]);
const periods = ref([]);
const blockedMap = ref({}); // key: "dayId_periodId" => { id, reason }
const loading = ref(false);
const saving = ref(false);
const feedback = ref(null);
const reasonModal = ref(false);
const pendingSlot = ref(null);
const reasonText = ref('');
const searchQuery = ref('');

// Filtered teachers
const filteredTeachers = computed(() => {
    if (!searchQuery.value) return props.teachers;
    const q = searchQuery.value.toLowerCase();
    return props.teachers.filter(t =>
        t.full_name.toLowerCase().includes(q) ||
        (t.employee_id && t.employee_id.toLowerCase().includes(q))
    );
});

// Block count
const blockedCount = computed(() => Object.keys(blockedMap.value).length);

// Load grid data when teacher changes
const loadGrid = async () => {
    if (!selectedTeacher.value) return;
    loading.value = true;
    feedback.value = null;

    try {
        const res = await axios.get(route('teacher-unavailability.grid-data'), {
            params: { teacher_id: selectedTeacher.value.id }
        });
        days.value = res.data.days;
        periods.value = res.data.periods;

        const map = {};
        res.data.blocked.forEach(b => {
            map[b.key] = { id: b.id, reason: b.reason };
        });
        blockedMap.value = map;
    } catch (err) {
        console.error('Failed to load grid data', err);
        feedback.value = { type: 'error', message: 'Failed to load grid data.' };
    } finally {
        loading.value = false;
    }
};

watch(selectedTeacher, () => {
    if (selectedTeacher.value) loadGrid();
});

// Check if slot is blocked
const isBlocked = (dayId, periodId) => {
    return !!blockedMap.value[`${dayId}_${periodId}`];
};

const getBlockReason = (dayId, periodId) => {
    return blockedMap.value[`${dayId}_${periodId}`]?.reason || null;
};

// Toggle a single slot
const toggleSlot = async (dayId, periodId) => {
    if (!selectedTeacher.value) return;

    const key = `${dayId}_${periodId}`;
    const wasBlocked = isBlocked(dayId, periodId);

    // If blocking, optionally ask for reason (right-click or hold)
    // For simple click: toggle immediately
    saving.value = true;
    try {
        const res = await axios.post(route('teacher-unavailability.toggle'), {
            teacher_id: selectedTeacher.value.id,
            day_id: dayId,
            period_id: periodId,
            reason: null,
        });

        if (wasBlocked) {
            delete blockedMap.value[key];
        } else {
            blockedMap.value[key] = { id: null, reason: null };
        }
        // Trigger reactivity
        blockedMap.value = { ...blockedMap.value };

    } catch (err) {
        console.error('Toggle failed', err);
        feedback.value = { type: 'error', message: 'Failed to toggle slot.' };
    } finally {
        saving.value = false;
    }
};

// Right-click to add with reason
const rightClickSlot = (e, dayId, periodId) => {
    e.preventDefault();
    pendingSlot.value = { dayId, periodId };
    reasonText.value = getBlockReason(dayId, periodId) || '';
    reasonModal.value = true;
};

const confirmWithReason = async () => {
    if (!pendingSlot.value || !selectedTeacher.value) return;

    saving.value = true;
    const { dayId, periodId } = pendingSlot.value;
    const key = `${dayId}_${periodId}`;

    try {
        // If already blocked, unblock first
        if (isBlocked(dayId, periodId)) {
            await axios.post(route('teacher-unavailability.toggle'), {
                teacher_id: selectedTeacher.value.id,
                day_id: dayId,
                period_id: periodId,
            });
        }

        // Block with reason
        await axios.post(route('teacher-unavailability.toggle'), {
            teacher_id: selectedTeacher.value.id,
            day_id: dayId,
            period_id: periodId,
            reason: reasonText.value || null,
        });

        blockedMap.value[key] = { id: null, reason: reasonText.value || null };
        blockedMap.value = { ...blockedMap.value };
    } catch (err) {
        console.error('Block with reason failed', err);
    } finally {
        saving.value = false;
        reasonModal.value = false;
        pendingSlot.value = null;
        reasonText.value = '';
    }
};

// Clear all blocks for teacher
const clearAll = async () => {
    if (!selectedTeacher.value || blockedCount.value === 0) return;
    if (!confirm(`Clear all ${blockedCount.value} blocked slots for ${selectedTeacher.value.full_name}?`)) return;

    saving.value = true;
    try {
        await axios.post(route('teacher-unavailability.clear'), {
            teacher_id: selectedTeacher.value.id,
        });
        blockedMap.value = {};
        feedback.value = { type: 'success', message: 'All blocks cleared.' };
    } catch (err) {
        console.error('Clear failed', err);
        feedback.value = { type: 'error', message: 'Failed to clear blocks.' };
    } finally {
        saving.value = false;
    }
};

// Block entire day
const blockEntireDay = async (dayId) => {
    if (!selectedTeacher.value) return;
    saving.value = true;

    const slots = [];
    for (const period of periods.value) {
        const key = `${dayId}_${period.id}`;
        if (!blockedMap.value[key]) {
            slots.push({ day_id: dayId, period_id: period.id });
        }
    }

    // Toggle each unblocked slot
    for (const slot of slots) {
        try {
            await axios.post(route('teacher-unavailability.toggle'), {
                teacher_id: selectedTeacher.value.id,
                day_id: slot.day_id,
                period_id: slot.period_id,
            });
            blockedMap.value[`${slot.day_id}_${slot.period_id}`] = { id: null, reason: null };
        } catch (err) { /* continue */ }
    }

    blockedMap.value = { ...blockedMap.value };
    saving.value = false;
};

// Format time
const formatTime = (time) => {
    if (!time) return '';
    return time.substring(0, 5);
};
</script>

<template>
    <Head title="Teacher Unavailability" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-2 text-white">
                <CalendarDaysIcon class="w-6 h-6" />
                <h2 class="font-semibold text-xl leading-tight">Teacher Unavailability</h2>
            </div>
        </template>

        <div class="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto">
            <!-- Info Banner -->
            <div class="mb-6 bg-blue-50 border border-blue-200 rounded-lg p-4 text-sm text-blue-800">
                <p class="font-medium">Click-to-Block Grid</p>
                <p class="mt-1">Select a teacher, then click on any period to mark it as unavailable.
                    Right-click to add a reason. Blocked slots are respected by the timetable generator.</p>
            </div>

            <div class="flex flex-col lg:flex-row gap-6">
                <!-- Teacher Selection Panel -->
                <div class="w-full lg:w-72 flex-shrink-0">
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                        <h3 class="font-semibold text-gray-800 mb-3">Select Teacher</h3>

                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search teachers..."
                            class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500 mb-3"
                        />

                        <div class="max-h-[60vh] overflow-y-auto space-y-1">
                            <button
                                v-for="teacher in filteredTeachers"
                                :key="teacher.id"
                                @click="selectedTeacher = teacher"
                                class="w-full text-left px-3 py-2 rounded-md text-sm transition-colors"
                                :class="selectedTeacher?.id === teacher.id
                                    ? 'bg-green-100 text-green-800 font-medium border border-green-300'
                                    : 'hover:bg-gray-50 text-gray-700'"
                            >
                                <div class="font-medium truncate">{{ teacher.full_name }}</div>
                                <div class="text-xs text-gray-500">{{ teacher.employee_id }} &middot; {{ teacher.designation }}</div>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Grid Panel -->
                <div class="flex-1">
                    <div v-if="!selectedTeacher" class="bg-white rounded-lg shadow-sm border border-gray-200 p-12 text-center text-gray-500">
                        <CalendarDaysIcon class="w-12 h-12 mx-auto mb-3 text-gray-300" />
                        <p>Select a teacher from the left panel to manage their unavailability.</p>
                    </div>

                    <div v-else class="bg-white rounded-lg shadow-sm border border-gray-200">
                        <!-- Grid Header -->
                        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                            <div>
                                <h3 class="font-semibold text-gray-800">
                                    {{ selectedTeacher.full_name }}
                                </h3>
                                <p class="text-sm text-gray-500">
                                    {{ blockedCount }} slot{{ blockedCount !== 1 ? 's' : '' }} blocked
                                </p>
                            </div>
                            <button
                                v-if="blockedCount > 0"
                                @click="clearAll"
                                :disabled="saving"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-50 text-red-700 rounded-md text-sm hover:bg-red-100 border border-red-200 transition-colors disabled:opacity-50"
                            >
                                <TrashIcon class="w-4 h-4" />
                                Clear All
                            </button>
                        </div>

                        <!-- Loading -->
                        <div v-if="loading" class="p-12 text-center text-gray-500">
                            <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-green-600 mx-auto mb-3"></div>
                            Loading grid...
                        </div>

                        <!-- Grid Table -->
                        <div v-else class="overflow-x-auto p-4">
                            <table class="w-full border-collapse">
                                <thead>
                                    <tr>
                                        <th class="p-2 text-xs font-medium text-gray-500 text-left w-24">Period</th>
                                        <th
                                            v-for="day in days"
                                            :key="day.id"
                                            class="p-2 text-xs font-medium text-gray-700 text-center min-w-[100px]"
                                        >
                                            <div>{{ day.name }}</div>
                                            <button
                                                @click="blockEntireDay(day.id)"
                                                class="text-[10px] text-blue-600 hover:text-blue-800 mt-0.5"
                                                title="Block entire day"
                                            >
                                                Block Day
                                            </button>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="period in periods" :key="period.id">
                                        <td class="p-2 text-xs text-gray-600 border-t border-gray-100">
                                            <div class="font-medium">{{ period.label }}</div>
                                            <div class="text-gray-400">{{ formatTime(period.start_time) }}-{{ formatTime(period.end_time) }}</div>
                                        </td>
                                        <td
                                            v-for="day in days"
                                            :key="day.id"
                                            class="p-1 border-t border-gray-100 text-center"
                                        >
                                            <button
                                                @click="toggleSlot(day.id, period.id)"
                                                @contextmenu="rightClickSlot($event, day.id, period.id)"
                                                :disabled="saving"
                                                class="w-full h-12 rounded-md border-2 transition-all duration-150 text-xs font-medium relative group"
                                                :class="isBlocked(day.id, period.id)
                                                    ? 'bg-red-100 border-red-400 text-red-700 hover:bg-red-200 shadow-inner'
                                                    : 'bg-green-50 border-green-200 text-green-600 hover:bg-green-100 hover:border-green-400'"
                                                :title="isBlocked(day.id, period.id)
                                                    ? (getBlockReason(day.id, period.id) || 'Blocked - Click to unblock')
                                                    : 'Available - Click to block'"
                                            >
                                                <template v-if="isBlocked(day.id, period.id)">
                                                    <XMarkIcon class="w-5 h-5 mx-auto" />
                                                    <span v-if="getBlockReason(day.id, period.id)" class="absolute bottom-0.5 left-0 right-0 text-[9px] truncate px-1">
                                                        {{ getBlockReason(day.id, period.id) }}
                                                    </span>
                                                </template>
                                                <template v-else>
                                                    <CheckIcon class="w-5 h-5 mx-auto opacity-30 group-hover:opacity-60" />
                                                </template>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Legend -->
                        <div class="px-4 pb-4 flex items-center gap-6 text-xs text-gray-500">
                            <div class="flex items-center gap-1.5">
                                <div class="w-4 h-4 rounded bg-green-50 border-2 border-green-200"></div>
                                Available
                            </div>
                            <div class="flex items-center gap-1.5">
                                <div class="w-4 h-4 rounded bg-red-100 border-2 border-red-400"></div>
                                Blocked / Unavailable
                            </div>
                            <div class="text-gray-400">Right-click to add a reason</div>
                        </div>
                    </div>

                    <!-- Feedback -->
                    <div v-if="feedback" class="mt-4 p-3 rounded-lg text-sm"
                         :class="feedback.type === 'success' ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'">
                        {{ feedback.message }}
                    </div>
                </div>
            </div>
        </div>

        <!-- Reason Modal -->
        <Teleport to="body">
            <div v-if="reasonModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
                <div class="bg-white rounded-lg shadow-xl w-full max-w-sm mx-4 p-5">
                    <h3 class="font-semibold text-gray-800 mb-3">Block Reason (Optional)</h3>
                    <input
                        v-model="reasonText"
                        type="text"
                        placeholder="e.g., Staff meeting, Personal leave..."
                        class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500"
                        @keyup.enter="confirmWithReason"
                        autofocus
                    />
                    <div class="flex gap-2 mt-4">
                        <button
                            @click="confirmWithReason"
                            class="flex-1 px-4 py-2 bg-red-600 text-white rounded-md text-sm font-medium hover:bg-red-700 transition-colors"
                        >
                            Block Slot
                        </button>
                        <button
                            @click="reasonModal = false; pendingSlot = null;"
                            class="px-4 py-2 bg-gray-100 text-gray-700 rounded-md text-sm font-medium hover:bg-gray-200 transition-colors"
                        >
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>
