<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import {
    XMarkIcon,
    CheckIcon,
    TrashIcon,
    CalendarDaysIcon,
} from '@heroicons/vue/24/outline';

const props = defineProps({
    teacher: Object,
    allocations: Array,
    weeklyPeriods: Number,
    unavailability: Object, // { days, periods, blocked }
});
const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');
const t = computed(() => props.teacher);

// Unavailability state
const blockedMap = ref({});
const saving = ref(false);
const feedback = ref(null);
const reasonModal = ref(false);
const pendingSlot = ref(null);
const reasonText = ref('');
const showUnavailability = ref(false);

// Initialize blocked map from props
const initBlockedMap = () => {
    const map = {};
    if (props.unavailability?.blocked) {
        props.unavailability.blocked.forEach(b => {
            map[b.key] = { id: b.id, reason: b.reason };
        });
    }
    blockedMap.value = map;
};
initBlockedMap();

const blockedCount = computed(() => Object.keys(blockedMap.value).length);
const days = computed(() => props.unavailability?.days || []);
const periods = computed(() => props.unavailability?.periods || []);

const isBlocked = (dayId, periodId) => !!blockedMap.value[`${dayId}_${periodId}`];
const getBlockReason = (dayId, periodId) => blockedMap.value[`${dayId}_${periodId}`]?.reason || null;

const formatTime = (time) => time ? time.substring(0, 5) : '';

const toggleSlot = async (dayId, periodId) => {
    saving.value = true;
    const key = `${dayId}_${periodId}`;
    const wasBlocked = isBlocked(dayId, periodId);

    try {
        await axios.post(route('teacher-unavailability.toggle'), {
            teacher_id: t.value.id,
            day_id: dayId,
            period_id: periodId,
            reason: null,
        });

        if (wasBlocked) {
            delete blockedMap.value[key];
        } else {
            blockedMap.value[key] = { id: null, reason: null };
        }
        blockedMap.value = { ...blockedMap.value };
    } catch (err) {
        feedback.value = { type: 'error', message: 'Failed to toggle slot.' };
    } finally {
        saving.value = false;
    }
};

const rightClickSlot = (e, dayId, periodId) => {
    e.preventDefault();
    pendingSlot.value = { dayId, periodId };
    reasonText.value = getBlockReason(dayId, periodId) || '';
    reasonModal.value = true;
};

const confirmWithReason = async () => {
    if (!pendingSlot.value) return;
    saving.value = true;
    const { dayId, periodId } = pendingSlot.value;
    const key = `${dayId}_${periodId}`;

    try {
        if (isBlocked(dayId, periodId)) {
            await axios.post(route('teacher-unavailability.toggle'), {
                teacher_id: t.value.id, day_id: dayId, period_id: periodId,
            });
        }
        await axios.post(route('teacher-unavailability.toggle'), {
            teacher_id: t.value.id, day_id: dayId, period_id: periodId,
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

const clearAll = async () => {
    if (blockedCount.value === 0) return;
    if (!confirm(`Clear all ${blockedCount.value} blocked slots for ${t.value.full_name}?`)) return;
    saving.value = true;
    try {
        await axios.post(route('teacher-unavailability.clear'), { teacher_id: t.value.id });
        blockedMap.value = {};
        feedback.value = { type: 'success', message: 'All blocks cleared.' };
    } catch (err) {
        feedback.value = { type: 'error', message: 'Failed to clear blocks.' };
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <Head :title="t.full_name" />
    <AuthenticatedLayout>
        <template #header>Teacher Profile</template>

        <div class="max-w-5xl mx-auto py-6 space-y-6">
            <Link :href="route('teachers.index')" class="inline-flex items-center text-sm text-gray-600 hover:text-[#2c5f2d] font-medium">
                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Back to Teachers
            </Link>

            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="bg-gradient-to-r from-[#2c5f2d] to-[#3a7a3b] p-6 text-white">
                    <div class="flex items-center gap-6">
                        <div class="w-24 h-24 rounded-full bg-white/20 flex items-center justify-center text-3xl font-bold border-4 border-white/30 overflow-hidden">
                            <img v-if="t.photo_path" :src="'/' + t.photo_path" class="w-full h-full object-cover" />
                            <span v-else>{{ t.full_name?.charAt(0) }}</span>
                        </div>
                        <div>
                            <h1 class="text-2xl font-bold">{{ t.title }} {{ t.full_name }}</h1>
                            <p class="text-green-100 mt-1">{{ t.designation }} | {{ t.service_grade }}</p>
                            <div class="flex items-center gap-3 mt-2">
                                <span class="px-3 py-1 rounded-full text-xs font-bold" :class="t.status === 'Active' ? 'bg-green-400/30 text-green-100' : 'bg-red-400/30 text-red-100'">{{ t.status }}</span>
                                <span class="px-3 py-1 bg-white/20 rounded-full text-xs font-bold">REG: {{ t.teacher_reg_no || '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <!-- Personal -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Personal</h3>
                            <div class="space-y-3">
                                <div><span class="text-xs font-bold text-gray-400 uppercase">NIC</span><p class="text-sm font-medium">{{ t.nic }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Gender</span><p class="text-sm font-medium">{{ t.gender }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Date of Birth</span><p class="text-sm font-medium">{{ t.dob || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Address</span><p class="text-sm font-medium">{{ t.address || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Phone</span><p class="text-sm font-medium">{{ t.phone }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Email</span><p class="text-sm font-medium">{{ t.email || '-' }}</p></div>
                            </div>
                        </div>

                        <!-- Service -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Service Details</h3>
                            <div class="space-y-3">
                                <div><span class="text-xs font-bold text-gray-400 uppercase">EPF No</span><p class="text-sm font-medium">{{ t.epf_no || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Teacher Reg No</span><p class="text-sm font-medium">{{ t.teacher_reg_no || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Salary Increment Date</span><p class="text-sm font-medium">{{ t.salary_increment_date || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Appointment Date</span><p class="text-sm font-medium">{{ t.appointment_date || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Joined School</span><p class="text-sm font-medium">{{ t.date_joined_school || '-' }}</p></div>
                                <div>
                                    <span class="text-xs font-bold text-gray-400 uppercase">Subjects</span>
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        <span v-for="sub in (t.subject || [])" :key="sub" class="px-2 py-0.5 bg-green-50 text-green-700 rounded text-xs font-bold border border-green-200">{{ sub }}</span>
                                        <span v-if="!t.subject?.length" class="text-sm text-gray-400">-</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Workload -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Workload</h3>
                            <div class="bg-blue-50 rounded-xl p-4 border border-blue-100 text-center">
                                <p class="text-3xl font-bold text-blue-700">{{ weeklyPeriods || 0 }}</p>
                                <p class="text-xs text-blue-500 font-bold mt-1">Periods / Week</p>
                            </div>

                            <div v-if="allocations?.length" class="space-y-2">
                                <h4 class="text-xs font-bold text-gray-500 uppercase">Current Allocations</h4>
                                <div v-for="(a, i) in allocations" :key="i" class="flex items-center gap-2 text-xs bg-gray-50 rounded-lg px-3 py-2 border">
                                    <span class="font-bold text-gray-700">{{ a.subject }}</span>
                                    <span class="text-gray-400">|</span>
                                    <span class="text-gray-500">{{ a.class }}</span>
                                </div>
                            </div>
                            <p v-else class="text-sm text-gray-400 italic">No allocations</p>

                            <!-- Unavailability Summary -->
                            <div v-if="isAdmin" class="mt-3">
                                <div class="flex items-center justify-between">
                                    <h4 class="text-xs font-bold text-gray-500 uppercase flex items-center gap-1">
                                        <CalendarDaysIcon class="w-3.5 h-3.5" />
                                        Unavailability
                                    </h4>
                                    <span class="text-xs font-bold px-2 py-0.5 rounded-full"
                                        :class="blockedCount > 0 ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'">
                                        {{ blockedCount }} slot{{ blockedCount !== 1 ? 's' : '' }}
                                    </span>
                                </div>
                                <button
                                    @click="showUnavailability = !showUnavailability"
                                    class="mt-1.5 w-full text-xs font-medium text-center py-1.5 rounded-lg transition-colors"
                                    :class="showUnavailability ? 'bg-red-50 text-red-700 border border-red-200 hover:bg-red-100' : 'bg-gray-100 text-gray-600 border border-gray-200 hover:bg-gray-200'">
                                    {{ showUnavailability ? 'Hide Grid' : 'Manage Unavailability' }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Unavailability Grid (expandable, admin only) -->
                    <div v-if="isAdmin && showUnavailability" class="mt-6 pt-6 border-t">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center gap-2">
                                <CalendarDaysIcon class="w-5 h-5 text-gray-600" />
                                <h3 class="font-bold text-gray-800">Unavailability Grid</h3>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    v-if="blockedCount > 0"
                                    @click="clearAll"
                                    :disabled="saving"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 bg-red-50 text-red-700 rounded-md text-xs font-medium hover:bg-red-100 border border-red-200 transition-colors disabled:opacity-50">
                                    <TrashIcon class="w-3.5 h-3.5" />
                                    Clear All
                                </button>
                            </div>
                        </div>

                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-800 mb-4">
                            Click to block/unblock. Right-click to add a reason. Blocked slots are respected by the timetable generator.
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse">
                                <thead>
                                    <tr>
                                        <th class="p-2 text-xs font-medium text-gray-500 text-left w-24">Period</th>
                                        <th v-for="day in days" :key="day.id" class="p-2 text-xs font-medium text-gray-700 text-center min-w-[90px]">
                                            {{ day.name }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="period in periods" :key="period.id">
                                        <td class="p-2 text-xs text-gray-600 border-t border-gray-100">
                                            <div class="font-medium">{{ period.label }}</div>
                                            <div class="text-gray-400 text-[10px]">{{ formatTime(period.start_time) }}-{{ formatTime(period.end_time) }}</div>
                                        </td>
                                        <td v-for="day in days" :key="day.id" class="p-1 border-t border-gray-100 text-center">
                                            <button
                                                @click="toggleSlot(day.id, period.id)"
                                                @contextmenu="rightClickSlot($event, day.id, period.id)"
                                                :disabled="saving"
                                                class="w-full h-10 rounded-md border-2 transition-all duration-150 text-xs font-medium relative group"
                                                :class="isBlocked(day.id, period.id)
                                                    ? 'bg-red-100 border-red-400 text-red-700 hover:bg-red-200 shadow-inner'
                                                    : 'bg-green-50 border-green-200 text-green-600 hover:bg-green-100 hover:border-green-400'"
                                                :title="isBlocked(day.id, period.id)
                                                    ? (getBlockReason(day.id, period.id) || 'Blocked - Click to unblock')
                                                    : 'Available - Click to block'"
                                            >
                                                <template v-if="isBlocked(day.id, period.id)">
                                                    <XMarkIcon class="w-4 h-4 mx-auto" />
                                                    <span v-if="getBlockReason(day.id, period.id)" class="absolute bottom-0 left-0 right-0 text-[8px] truncate px-0.5">
                                                        {{ getBlockReason(day.id, period.id) }}
                                                    </span>
                                                </template>
                                                <template v-else>
                                                    <CheckIcon class="w-4 h-4 mx-auto opacity-30 group-hover:opacity-60" />
                                                </template>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Legend -->
                        <div class="mt-3 flex items-center gap-6 text-xs text-gray-500">
                            <div class="flex items-center gap-1.5">
                                <div class="w-3 h-3 rounded bg-green-50 border-2 border-green-200"></div>
                                Available
                            </div>
                            <div class="flex items-center gap-1.5">
                                <div class="w-3 h-3 rounded bg-red-100 border-2 border-red-400"></div>
                                Blocked
                            </div>
                            <div class="text-gray-400">Right-click to add a reason</div>
                        </div>

                        <!-- Feedback -->
                        <div v-if="feedback" class="mt-3 p-3 rounded-lg text-sm"
                             :class="feedback.type === 'success' ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'">
                            {{ feedback.message }}
                        </div>
                    </div>

                    <div v-if="isAdmin" class="mt-6 pt-6 border-t flex gap-3">
                        <Link :href="route('teachers.edit', t.id)" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-lg text-sm font-bold hover:bg-[#1e4420] transition-colors">Edit Teacher</Link>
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
                            class="flex-1 px-4 py-2 bg-red-600 text-white rounded-md text-sm font-medium hover:bg-red-700 transition-colors">
                            Block Slot
                        </button>
                        <button
                            @click="reasonModal = false; pendingSlot = null;"
                            class="px-4 py-2 bg-gray-100 text-gray-700 rounded-md text-sm font-medium hover:bg-gray-200 transition-colors">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>
