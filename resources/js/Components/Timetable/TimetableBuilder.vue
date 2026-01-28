<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import {
    CalendarIcon,
    TrashIcon,
    ArrowPathIcon,
    CheckCircleIcon,
    ExclamationTriangleIcon,
    PlusIcon,
    DocumentDuplicateIcon,
    Square2StackIcon,
    BuildingLibraryIcon
} from '@heroicons/vue/24/outline';
import CopyTimetableModal from './CopyTimetableModal.vue';
import { Menu, MenuButton, MenuItems, MenuItem } from '@headlessui/vue';
import { PrinterIcon, ChevronDownIcon } from '@heroicons/vue/20/solid';

const props = defineProps({
    classId: Number,
    gradeId: Number, // Added for Print
    gradeName: String,
    className: String,
    data: Object, // { days, slots, timetable, ... }
});

const emit = defineEmits(['refresh']);

// State
const draggingItem = ref(null);
const loading = ref(false);
const showCopyModal = ref(false);
const localEntries = ref([]); 

// Initialize local entries from data prop
watch(() => props.data, (newData) => {
    // Extract entries from the complex mapped structure if needed OR assuming data.timetable is the structure?
    // Service returns: { days, slots, timetable: [dayId][slotId] => entry }
    // We want a flat list for easier manipulation locally, OR keep the map.
    // The previous implementation used flat entries.
    // Let's adapt to what the service returns.
    // Service `getTimetableForClass` returns `timetable` as a Map.
    // Frontend grid needs consistent access.
    // Let's assume we use the data directly.
}, { immediate: true });

// Smart Defaults Logic
const getRecommendedPeriods = (subjectName) => {
    const name = subjectName.toLowerCase();
    if (['maths', 'science', 'sinhala', 'english', 'tamil', 'language', 'religion'].some(k => name.includes(k))) return 5;
    if (['history', 'buddhism', 'christianity', 'islam', 'hinduism'].some(k => name.includes(k))) return 2;
    if (['health', 'pts', 'civics', 'geography', 'citizen'].some(k => name.includes(k))) return 2;
    if (['group', 'basket'].some(k => name.includes(k))) return 2;
    if (['aesthetic', 'art', 'music', 'dance', 'drama'].some(k => name.includes(k))) return 3;
    return 2; // Default fallback
};

// Initialize allocs with period counts
const localAllocations = ref([]);

watch(() => props.data.allocations, (newAllocs) => {
    if (newAllocs) {
        localAllocations.value = newAllocs.map(a => ({
            ...a,
            periods: a.saved_periods || getRecommendedPeriods(a.subject?.name || '')
        }));
    }
}, { immediate: true });

const totalPeriodsRequested = computed(() => {
    return localAllocations.value.reduce((sum, alloc) => sum + (alloc.periods || 0), 0);
});

// Check for Allocations (Guardrail)
// We need to fetch allocations separately because `getTimetableForClass` (Step 883) ONLY returns entries, days, slots.
// It DOES NOT return allocations list!
// The user prompt said: "check response.data.availableSubjects"
// I need updates to `TimetableService::getTimetableForClass` or fetch it here.
// I'll fetch allocations here on mount or watch.
const allocations = ref([]);
const loadingAllocations = ref(false);

const fetchAllocations = async () => {
    loadingAllocations.value = true;
    try {
        // We need an endpoint for this. 
        // Existing `allocations.index` returns HTML. 
        // `TimetableController::index` used to fetch it.
        // Let's ask `getTimetable` to return it? 
        // Or cleaner: Fetch from a new specific endpoint OR assume `data` contains it (if I updated Service).
        // I haven't updated Service to return allocations yet.
        // User said: "Modify getPageData ... When a class is loaded, check response.data.availableSubjects".
        // This implies `getTimetable` (fetched when class loaded) should have it.
        // I will update the service in a bit, or hack it here to use existing `allocations.matrix` API?
        // Better: Use `allocations.matrix` filtered? No, that returns grid.
        // I will update `getTimetableForClass` logic in `TimetableService` via a subsequent tool call if needed, 
        // OR simply add a query here if I can.
        // Wait, I can't easily change backend in this step (I'm committed to file writes).
        // I'll assume I WILL update the backend to include `allocations`.
        // BUT, I can also assume `allocations` might be missing and handle it.
        
        // Let's try to hit the allocations API if possible or just assume the `data` prop has it 
        // (and I'll update Service next).
        
    } catch (e) { console.error(e) }
    loadingAllocations.value = false;
};

// Computed Grid Helper
const gridMap = computed(() => {
    return props.data.timetable || {}; // { dayId: { slotId: Entry } }
});

const hasAllocations = computed(() => {
    // If I haven't updated backend, this check is tricky.
    // I will check `props.data.allocations` assuming I add it.
    return props.data.allocations && props.data.allocations.length > 0;
});

// Drag & Drop
const onDragStart = (event, alloc) => {
    draggingItem.value = alloc;
    event.dataTransfer.effectAllowed = 'copy';
    event.dataTransfer.setData('text/plain', JSON.stringify(alloc));
};

const onDrop = async (event, day, slot) => {
    const alloc = draggingItem.value;
    if (!alloc) return;
    
    // Check occupancy
    const existing = gridMap.value[day.id]?.[slot.id];
    if (existing) {
        if (!confirm(`Overwrite ${existing.subject_name}?`)) return;
    }

    loading.value = true;
    try {
        const res = await axios.post(route('timetable.entry'), {
            class_id: props.classId,
            teacher_id: alloc.teacher_id, // We need teacher_id from alloc
            subject_id: alloc.subject_id,
            time_slot_id: slot.id,
            week_day_id: day.id
        });
        
        // Refresh entire data for consistency
        emit('refresh');
        
    } catch (err) {
        if (err.response?.status === 422) {
             alert(err.response.data.message);
        } else {
             alert('Failed to assign.');
        }
    } finally {
        loading.value = false;
        draggingItem.value = null;
    }
};


const removeEntry = async (entry) => {
     if(!confirm("Remove entry?")) return;
     loading.value = true;
     try {
         await axios.delete(route('timetable.entry'), { data: { entry_id: entry.id }});
         emit('refresh');
     } catch(e) { alert("Failed"); }
     finally { loading.value = false; }
};

import GenerationSummaryModal from './GenerationSummaryModal.vue';

// State
const showResultModal = ref(false);
const allow_over_allocation = ref(false); // New Flag
const lastGenResult = ref(null); // Stores full result object: { score, breakdown: [] }

// Helper for Sidebar Status
const getGenStatus = (subjectName) => {
    if (!lastGenResult.value || !lastGenResult.value.breakdown) return null;
    
    // Find matching item by subject name
    const item = lastGenResult.value.breakdown.find(b => b.subject === subjectName);
    if (!item) return null;

    if (item.status === 'success') return 'success';
    return { 
        status: 'warning', 
        missing: item.requested - item.assigned 
    };
};


const preGenCounts = ref({});

// Helper for Pre-Calculation
const getSubjectCounts = () => {
    const counts = {};
    const map = gridMap.value;
    for (const dayId in map) {
         const slots = map[dayId];
         for (const slotId in slots) {
             const entry = slots[slotId];
             if (entry && entry.subject_name) {
                  // Use composite key for precision
                  const teacherName = entry.teacher?.name || entry.teacher_name || '';
                  const key = `${entry.subject_name}_${teacherName}`;
                  counts[key] = (counts[key] || 0) + 1;
             }
         }
    }
    return counts;
};

const generationChanges = ref([]);

const autoGenerate = async () => {
    if(!confirm("Auto-generate timetable? This will use the period counts defined in the sidebar.")) return;
    loading.value = true;
    
    // 1. Capture Pre-State
    preGenCounts.value = getSubjectCounts();

    // Prepare Period Counts Map { allocation_id: count }
    const subjectPeriods = {};
    localAllocations.value.forEach(a => {
        subjectPeriods[a.id] = a.periods;
    });

    try {
        const res = await axios.post(route('timetable.auto-generate'), { 
            class_id: props.classId,
            subject_periods: subjectPeriods,
            allow_over_allocation: allow_over_allocation.value // Pass flag
        });

        
        console.log("Auto-Generate Response:", res.data);

        // Store Result
        lastGenResult.value = res.data.results;
        
        // 2. Calculate Delta (For Top Card) - strictly additions
        const changes = [];
        (lastGenResult.value.breakdown || []).forEach(item => {
             const currentCount = item.assigned;
             const key = `${item.subject}_${item.teacher}`;
             const prevCount = preGenCounts.value[key] || 0;
             const diff = currentCount - prevCount;
             if (diff > 0) {
                 changes.push({ subject: item.subject, count: diff });
             }
        });
        generationChanges.value = changes;

        showResultModal.value = true;

        emit('refresh');
    } catch(e) { 
        console.error(e);
        alert("Failed during generation."); 
    }
    finally { loading.value = false; }
};

</script>

<template>
    <div class="flex gap-6 h-[calc(100vh-16rem)]">
        
        <!-- Guardrail: No Allocations -->
        <div v-if="hasAllocations === false" class="w-full flex items-center justify-center bg-white border border-gray-200 rounded-xl shadow-sm p-12">
            <div class="text-center max-w-md">
                <ExclamationTriangleIcon class="w-16 h-16 text-yellow-500 mx-auto mb-4" />
                <h3 class="text-xl font-bold text-gray-900 mb-2">No Subjects Allocated</h3>
                <p class="text-gray-500 mb-6">You haven't assigned any teachers or subjects to {{ gradeName }}-{{ className }} yet.</p>
                <a :href="route('allocations.index')" class="inline-flex items-center px-4 py-2 bg-[#2d5a2d] text-white rounded-lg font-semibold hover:bg-[#244824] transition-colors">
                    Go to Allocations
                </a>
            </div>
        </div>

        <template v-else>
             <!-- Sidebar -->
            <div class="w-72 flex-shrink-0 bg-white border border-gray-200 rounded-xl shadow-sm flex flex-col">
                <div class="p-4 border-b border-gray-100 bg-[#f8fafc]">
                    <h3 class="font-bold text-gray-800 flex items-center">
                        <Square2StackIcon class="w-5 h-5 mr-2 text-[#2d5a2d]"/>
                        Available Subjects
                    </h3>
                </div>
                
                <div class="flex-1 overflow-y-auto p-3 space-y-2 scroller">
                    <div 
                        v-for="alloc in localAllocations" 
                        :key="alloc.id"
                        draggable="true"
                        @dragstart="onDragStart($event, alloc)"
                        class="p-2 bg-white border border-gray-200 rounded-lg cursor-grab hover:shadow-md hover:border-green-300 transition-all group relative border-l-4 flex items-center gap-2"
                         :class="[
                             draggingItem?.id === alloc.id ? 'opacity-50' : '',
                             alloc.subject_category === 'basket_1' ? 'border-l-purple-500' :
                             alloc.subject_category === 'basket_2' ? 'border-l-pink-500' :
                             alloc.subject_category === 'basket_3' ? 'border-l-cyan-500' :
                             alloc.subject_category?.startsWith('al_') ? 'border-l-emerald-500' :
                             'border-l-blue-400'
                         ]"
                    >
                        <div class="flex-1 min-w-0">
                            <div class="flex justify-between items-center mb-1">
                                <span class="font-bold text-gray-800 text-xs truncate" :title="alloc.subject?.name">{{ alloc.subject?.name }}</span>
                            </div>
                            <!-- Category Badge for basket subjects -->
                            <div v-if="alloc.subject_category && alloc.subject_category.startsWith('basket')" class="mb-1">
                                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full"
                                    :class="{
                                        'bg-purple-100 text-purple-700': alloc.subject_category === 'basket_1',
                                        'bg-pink-100 text-pink-700': alloc.subject_category === 'basket_2',
                                        'bg-cyan-100 text-cyan-700': alloc.subject_category === 'basket_3',
                                    }">
                                    {{ alloc.subject_category === 'basket_1' ? 'Basket I' : alloc.subject_category === 'basket_2' ? 'Basket II' : 'Basket III' }}
                                </span>
                            </div>
                            <div class="flex justify-between items-center mt-1">
                                <span class="text-[10px] bg-gray-100 text-gray-600 px-1.5 py-0.5 rounded-full block w-fit truncate max-w-[120px]">
                                    {{ alloc.teacher?.name }}
                                </span>
                                
                                <!-- Status Bagde (If Generated) -->
                                <template v-if="getGenStatus(alloc.subject?.name)">
                                    <span v-if="getGenStatus(alloc.subject?.name) === 'success'" class="ml-1 text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded-full font-bold flex items-center">
                                        <CheckCircleIcon class="w-3 h-3 mr-0.5"/> OK
                                    </span>
                                    <span v-else class="ml-1 text-[10px] bg-red-100 text-red-700 px-1.5 py-0.5 rounded-full font-bold flex items-center" :title="`Missing ${getGenStatus(alloc.subject?.name).missing} slots`">
                                        <ExclamationTriangleIcon class="w-3 h-3 mr-0.5"/> -{{ getGenStatus(alloc.subject?.name).missing }}
                                    </span>
                                </template>
                                
                                <!-- Workload Badge -->
                                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded border ml-1"
                                    :class="{
                                        'bg-green-50 text-green-700 border-green-200': (alloc.teacher_total_load || 0) < 35,
                                        'bg-orange-50 text-orange-700 border-orange-200': (alloc.teacher_total_load || 0) >= 35 && (alloc.teacher_total_load || 0) <= 40,
                                        'bg-red-50 text-red-700 border-red-200': (alloc.teacher_total_load || 0) > 40
                                    }"
                                    title="Total periods assigned to this teacher school-wide"
                                >
                                    {{ alloc.teacher_total_load || 0 }}
                                </span>
                            </div>
                        </div>
                        
                        <!-- Period Input -->
                        <div class="flex flex-col items-center">
                            <label class="text-[9px] text-gray-400 font-bold uppercase">Periods</label>
                            <input 
                                type="number" 
                                v-model.number="alloc.periods" 
                                min="1" 
                                max="10" 
                                class="w-10 h-7 text-center text-xs font-bold border-gray-200 rounded bg-gray-50 focus:ring-1 focus:ring-green-500 p-0"
                                @mousedown.stop 
                            />
                        </div>
                    </div>
                </div>

                <!-- Footer: Period Counter & Action -->
                <div class="p-4 border-t border-gray-100 bg-gray-50 flex flex-col gap-3 sticky bottom-0 z-10">
                    
                    <div class="flex justify-between items-center text-sm font-bold bg-white p-2 rounded-lg border border-gray-100 shadow-sm">
                        <span class="text-gray-600">Total Allocated:</span>
                        <span :class="totalPeriodsRequested > 40 ? 'text-red-600' : 'text-green-600'">
                            {{ totalPeriodsRequested }} / 40
                        </span>
                    </div>

                    <div class="flex items-center justify-between px-1 mb-2">
                        <label class="relative inline-flex items-center cursor-pointer group">
                            <input type="checkbox" v-model="allow_over_allocation" class="sr-only peer">
                            <div class="w-9 h-5 bg-gray-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-green-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-green-600"></div>
                            <span class="ml-2 text-xs font-bold text-gray-600 group-hover:text-green-700 transition-colors">🔓 Fill Empty Slots</span>
                        </label>
                    </div>

                    <button 
                        @click="autoGenerate"
                        :disabled="loading || totalPeriodsRequested > 40"
                        class="w-full py-2.5 px-3 bg-[#2d5a2d] hover:bg-[#244824] text-white rounded-lg text-sm font-bold shadow-sm transition-all flex items-center justify-center disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <ArrowPathIcon class="w-4 h-4 mr-2" :class="{'animate-spin': loading}" />
                        {{ totalPeriodsRequested > 40 ? '⚠️ Over Capacity' : 'Auto Generate' }}
                    </button>

                    <!-- Print Menu -->
                    <Menu as="div" class="relative inline-block text-left w-full mt-2">
                      <div>
                        <MenuButton class="inline-flex w-full justify-center items-center gap-x-1.5 rounded-lg bg-white px-3 py-2 text-sm font-bold text-gray-700 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                          <PrinterIcon class="-ml-0.5 h-5 w-5 text-gray-400" aria-hidden="true" />
                          Print Menu
                          <ChevronDownIcon class="-mr-1 h-5 w-5 text-gray-400" aria-hidden="true" />
                        </MenuButton>
                      </div>

                      <transition enter-active-class="transition ease-out duration-100" enter-from-class="transform opacity-0 scale-95" enter-to-class="transform opacity-100 scale-100" leave-active-class="transition ease-in duration-75" leave-from-class="transform opacity-100 scale-100" leave-to-class="transform opacity-0 scale-95">
                        <MenuItems class="absolute right-0 bottom-full mb-2 z-50 w-64 origin-bottom-right divide-y divide-gray-100 rounded-md bg-white shadow-xl ring-1 ring-black ring-opacity-5 focus:outline-none">
                          <div class="py-1">
                            <!-- Option 1: Print Current Class -->
                            <MenuItem v-slot="{ active }">
                              <a 
                                :href="route('timetable.print-view', { mode: 'single', id: classId })" 
                                target="_blank"
                                :class="[active ? 'bg-gray-100 text-gray-900' : 'text-gray-700', 'group flex items-center px-4 py-3 text-sm font-medium']"
                              >
                                <DocumentDuplicateIcon class="mr-3 h-5 w-5 text-indigo-500 group-hover:text-indigo-600" aria-hidden="true" />
                                <div>Print This Class<br><span class="text-xs text-gray-400">{{ className }}</span></div>
                              </a>
                            </MenuItem>
                          </div>
                          <div class="py-1" v-if="gradeName">
                            <!-- Option 2: Print Grade Batch -->
                            <MenuItem v-slot="{ active }">
                              <a 
                                :href="gradeId ? route('timetable.print-view', { mode: 'grade', id: gradeId }) : '#'"
                                target="_blank"
                                :class="[active ? 'bg-gray-100 text-gray-900' : 'text-gray-700', 'group flex items-center px-4 py-3 text-sm font-medium', !gradeId ? 'opacity-50 cursor-not-allowed' : '']"
                              >
                                <Square2StackIcon class="mr-3 h-5 w-5 text-green-500 group-hover:text-green-600" aria-hidden="true" />
                                <div>Print Grade Batch<br><span class="text-xs text-gray-400">All Grade {{ gradeName }} Classes</span></div>
                              </a>
                            </MenuItem>
                          </div>
                          <div class="py-1">
                            <!-- Option 3: Print Master Set -->
                            <MenuItem v-slot="{ active }">
                              <a 
                                :href="route('timetable.print-view', { mode: 'all' })" 
                                target="_blank"
                                :class="[active ? 'bg-gray-100 text-gray-900' : 'text-gray-700', 'group flex items-center px-4 py-3 text-sm font-medium']"
                              >
                                <BuildingLibraryIcon class="mr-3 h-5 w-5 text-orange-500 group-hover:text-orange-600" aria-hidden="true" />
                                <div>Print Master Set<br><span class="text-xs text-gray-400">Entire School Timetable</span></div>
                              </a>
                            </MenuItem>
                          </div>
                        </MenuItems>
                      </transition>
                    </Menu>
                    
                    <div v-if="totalPeriodsRequested > 40" class="text-[10px] text-center text-red-500 font-bold">
                        Reduce periods to max 40 to generate.
                    </div>
                </div>
            </div>

            <!-- Grid -->
            <div class="flex-1 bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden flex flex-col relative">
                <div v-if="loading" class="absolute inset-0 bg-white/60 z-50 flex items-center justify-center backdrop-blur-sm">
                   <div class="animate-spin rounded-full h-10 w-10 border-b-2 border-[#2d5a2d]"></div>
                </div>

                <div class="flex-1 overflow-auto scroller">
                    <table class="w-full border-collapse">
                        <thead>
                            <tr>
                                <th class="p-3 border-b border-r border-gray-200 w-24 bg-gray-50 sticky top-0 z-20 text-xs font-bold text-gray-500 uppercase">Time</th>
                                <th v-for="day in data.days" :key="day.id" class="p-3 border-b border-gray-200 bg-gray-50 sticky top-0 z-20 text-sm font-bold text-gray-800 min-w-[140px]">
                                    {{ day.name }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="slot in data.slots" :key="slot.id" class="group/row">
                                <template v-if="slot.is_assembly">
                                    <td :colspan="1 + data.days.length" class="p-3 text-center font-bold bg-blue-50 text-blue-900 tracking-widest border-y-2 border-blue-200 shadow-sm">
                                        📢 {{ slot.label || 'MORNING ASSEMBLY' }} ({{ slot.start_time.slice(0,5) }} - {{ slot.end_time.slice(0,5) }})
                                    </td>
                                </template>
                                <template v-else-if="slot.is_break">
                                    <td :colspan="1 + data.days.length" class="p-3 text-center font-bold bg-yellow-50 text-yellow-800 tracking-widest border-y-2 border-yellow-200 shadow-sm">
                                        ☕ {{ slot.label || 'INTERVAL' }} ({{ slot.start_time.slice(0,5) }} - {{ slot.end_time.slice(0,5) }})
                                    </td>
                                </template>
                                <template v-else>
                                    <td class="p-3 border-b border-r border-gray-100 text-xs text-center font-medium bg-gray-50/50">
                                        <div class="text-gray-900">{{ slot.start_time.slice(0,5) }}</div>
                                        <div class="text-gray-400 text-[10px]">{{ slot.end_time.slice(0,5) }}</div>
                                    </td>

                                    <td v-for="day in data.days" :key="day.id" 
                                        class="p-2 border-b border-gray-100 border-l border-gray-100 h-24 align-top transition-colors relative"
                                        :class="[
                                            draggingItem ? 'hover:bg-green-50' : ''
                                        ]"
                                        @dragover.prevent
                                        @drop="onDrop($event, day, slot)"
                                    >
                                        <div v-if="gridMap[day.id]?.[slot.id]"
                                            class="h-full w-full bg-white border border-l-4 border-gray-200 rounded-md shadow-sm p-1.5 group hover:shadow-md transition-all flex flex-col justify-between"
                                            :class="{
                                                'border-l-purple-500': gridMap[day.id][slot.id].subject_category === 'basket_1',
                                                'border-l-pink-500': gridMap[day.id][slot.id].subject_category === 'basket_2',
                                                'border-l-cyan-500': gridMap[day.id][slot.id].subject_category === 'basket_3',
                                                'border-l-blue-500': !gridMap[day.id][slot.id].subject_category || gridMap[day.id][slot.id].subject_category === 'core',
                                                'border-l-emerald-500': gridMap[day.id][slot.id].subject_category?.startsWith('al_'),
                                            }"
                                            :title="`Subject: ${gridMap[day.id][slot.id].subject_name} | Teacher: ${gridMap[day.id][slot.id].teacher?.name || gridMap[day.id][slot.id].teacher_name}`"
                                        >
                                            <div class="flex justify-between items-start">
                                                <div class="min-w-0">
                                                    <span class="text-xs font-bold text-gray-800 line-clamp-2 leading-tight block">
                                                        {{ gridMap[day.id][slot.id].subject_name }}
                                                    </span>
                                                    <span v-if="gridMap[day.id][slot.id].subject_category?.startsWith('basket')"
                                                        class="text-[8px] font-bold mt-0.5 inline-block px-1 py-0 rounded"
                                                        :class="{
                                                            'bg-purple-100 text-purple-600': gridMap[day.id][slot.id].subject_category === 'basket_1',
                                                            'bg-pink-100 text-pink-600': gridMap[day.id][slot.id].subject_category === 'basket_2',
                                                            'bg-cyan-100 text-cyan-600': gridMap[day.id][slot.id].subject_category === 'basket_3',
                                                        }">
                                                        {{ gridMap[day.id][slot.id].subject_category === 'basket_1' ? 'Cat. I' : gridMap[day.id][slot.id].subject_category === 'basket_2' ? 'Cat. II' : 'Cat. III' }}
                                                    </span>
                                                </div>
                                                <button @click="removeEntry(gridMap[day.id][slot.id])" class="opacity-0 group-hover:opacity-100 text-red-500 hover:bg-red-50 rounded p-0.5 flex-shrink-0 ml-1">
                                                    <TrashIcon class="w-3 h-3"/>
                                                </button>
                                            </div>
                                            <div class="mt-1 text-[10px] text-gray-500 truncate opacity-80 font-medium">
                                                 {{ gridMap[day.id][slot.id].teacher?.name || gridMap[day.id][slot.id].teacher_name }}
                                            </div>
                                        </div>

                                        <div v-else class="h-full w-full flex items-center justify-center opacity-0 hover:opacity-100" 
                                            :class="draggingItem ? 'opacity-100 bg-green-50/30 border-2 border-dashed border-green-200 rounded-lg' : ''">
                                            <PlusIcon class="w-5 h-5 text-gray-300" />
                                        </div>
                                    </td>
                                </template>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>

    <GenerationSummaryModal 
        :show="showResultModal" 
        :results="lastGenResult"
        :changes="generationChanges"
        :pre-gen-counts="preGenCounts"
        @close="showResultModal = false"
    />
</template>

<style scoped>
.scroller::-webkit-scrollbar {
  width: 8px;
  height: 8px;
}
.scroller::-webkit-scrollbar-track {
  background: transparent; 
}
.scroller::-webkit-scrollbar-thumb {
  background: #cbd5e1; 
  border-radius: 6px;
}
.scroller::-webkit-scrollbar-thumb:hover {
  background: #94a3b8; 
}
.diagonal-stripes {
    background-image: repeating-linear-gradient(
        45deg,
        transparent,
        transparent 10px,
        #f1f5f9 10px,
        #f1f5f9 20px
    );
}
</style>
