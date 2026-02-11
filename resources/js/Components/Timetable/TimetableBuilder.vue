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
import { XCircleIcon } from '@heroicons/vue/24/solid';

const props = defineProps({
    classId: Number,
    gradeId: Number,
    gradeLevel: Number,
    gradeName: String,
    className: String,
    data: Object, // { days, slots, timetable, allocations, grade_level }
});

const emit = defineEmits(['refresh']);

// State
const draggingItem = ref(null);
const loading = ref(false);
const showCopyModal = ref(false);
const localEntries = ref([]);

// Effective grade level (from prop or API response)
const effectiveGradeLevel = computed(() => {
    return props.gradeLevel || props.data?.grade_level || null;
});

// ============================================================
// EDUCATION MINISTRY STANDARD PERIOD ALLOCATION TABLE
// Sri Lanka Ministry of Education - Weekly Period Structure
// ============================================================
const MINISTRY_PERIODS = {
    // PRIMARY SECTION
    1:  { total: 35, subjects: { 'first_language': 10, 'mathematics': 7, 'environmental': 11, 'religion': 5, 'combined': 1, 'second_language': 1 } },
    2:  { total: 35, subjects: { 'first_language': 10, 'mathematics': 7, 'environmental': 11, 'religion': 5, 'combined': 1, 'second_language': 1 } },
    3:  { total: 45, subjects: { 'first_language': 10, 'mathematics': 10, 'environmental': 12, 'religion': 4, 'combined': 1, 'english': 6, 'second_language': 2 } },
    4:  { total: 45, subjects: { 'first_language': 10, 'mathematics': 10, 'environmental': 12, 'religion': 4, 'combined': 1, 'english': 6, 'second_language': 2 } },
    5:  { total: 50, subjects: { 'first_language': 10, 'mathematics': 10, 'environmental': 15, 'religion': 4, 'combined': 1, 'optional': 1, 'english': 7, 'second_language': 2 } },
    // SECONDARY SECTION - Junior (Grades 6-9)
    6:  { total: 40, subjects: { 'religion': 2, 'first_language': 5, 'english': 5, 'mathematics': 5, 'science': 5, 'history': 2, 'geography': 2, 'citizenship': 2, 'technical': 3, 'aesthetic': 3, 'second_language': 2, 'health': 2, 'library': 1, 'non_allocated': 1 } },
    7:  { total: 40, subjects: { 'religion': 2, 'first_language': 5, 'english': 5, 'mathematics': 5, 'science': 5, 'history': 2, 'geography': 2, 'citizenship': 2, 'technical': 3, 'aesthetic': 3, 'second_language': 2, 'health': 2, 'library': 1, 'non_allocated': 1 } },
    8:  { total: 40, subjects: { 'religion': 2, 'first_language': 5, 'english': 5, 'mathematics': 5, 'science': 5, 'history': 2, 'geography': 2, 'citizenship': 2, 'technical': 3, 'aesthetic': 3, 'second_language': 2, 'health': 2, 'library': 1, 'non_allocated': 1 } },
    9:  { total: 40, subjects: { 'religion': 2, 'first_language': 5, 'english': 5, 'mathematics': 5, 'science': 5, 'history': 2, 'geography': 2, 'citizenship': 2, 'technical': 3, 'aesthetic': 3, 'second_language': 2, 'health': 2, 'library': 1, 'non_allocated': 1 } },
    // SECONDARY SECTION - Senior / O/L (Grades 10-11)
    // Government Standard: Religion(2) + Sinhala(5) + English(5) + Math(6) + Science(6) + History(3) + Library(1) + Non-Allocated(3) + Basket01(3) + Basket02(3) + Basket03(3) = 40
    10: { total: 40, subjects: { 'religion': 2, 'first_language': 5, 'english': 5, 'mathematics': 6, 'science': 6, 'history': 3, 'basket': 3, 'library': 1, 'non_allocated': 3 } },
    11: { total: 40, subjects: { 'religion': 2, 'first_language': 5, 'english': 5, 'mathematics': 6, 'science': 6, 'history': 3, 'basket': 3, 'library': 1, 'non_allocated': 3 } },
    // ADVANCED LEVEL (Grades 12-13)
    12: { total: 40, subjects: { 'al_main': 10, 'general_english': 6, 'git': 2, 'non_allocated': 2 } },
    13: { total: 40, subjects: { 'al_main': 10, 'general_english': 6, 'non_allocated': 4 } },
};

// Map a subject (by name and category) to its ministry standard key
const getMinistryKey = (subjectName, subjectCategory) => {
    if (!subjectName) return null;
    const name = subjectName.toLowerCase();

    // A/L main subjects
    if (['al_science', 'al_arts', 'al_commerce', 'al_tech'].includes(subjectCategory)) return 'al_main';

    // General English (A/L)
    if (name.includes('general english')) return 'general_english';

    // GIT / General Information Technology (A/L)
    if (name.includes('general info') || name === 'git' || name === 'g.i.t') return 'git';

    // Religion
    if (['buddhism', 'hinduism', 'islam', 'christianity', 'catholicism', 'religion', 'agama'].some(k => name.includes(k))) return 'religion';

    // First Language (Exclude Literature/Sahithya)
    if ((name.includes('sinhala') || name.includes('tamil')) && !name.includes('second') && !name.includes('literature') && !name.includes('sahithya')) return 'first_language';

    // English (Exclude Literature)
    if (name.includes('english') && !name.includes('literature') && !name.includes('general')) return 'english';

    // Mathematics (Exclude Optional)
    if (name.includes('math') && !name.includes('optional')) return 'mathematics';

    // Science (Exclude Health/Political)
    if (name.includes('science') && !name.includes('health') && !name.includes('politic')) return 'science';

    // History
    if (name.includes('history') || name.includes('ithihaasaya')) return 'history';

    // Geography (core in Gr 6-9, basket in Gr 10-11)
    if (name.includes('geography') || name.includes('geo')) return subjectCategory === 'basket' ? 'basket' : 'geography';

    // Citizenship Education
    if (['civic', 'citizen', 'purawasi'].some(k => name.includes(k))) return subjectCategory === 'basket' ? 'basket' : 'citizenship';

    // Applied Technical Skill / PTS / Design & Technology
    if (name === 'pts' || ['technical', 'design', 'technology'].some(k => name.includes(k))) return subjectCategory === 'basket' ? 'basket' : 'technical';

    // Aesthetic subjects (Art, Music, Dance, Drama)
    if (['art', 'music', 'dance', 'drama', 'aesthetic', 'sangeetha', 'chithra'].some(k => name.includes(k))) return subjectCategory === 'basket' ? 'basket' : 'aesthetic';

    // Health & Physical Education
    if (['health', 'physical', 'soukya'].some(k => name.includes(k))) return subjectCategory === 'basket' ? 'basket' : 'health';

    // Library
    if (name.includes('library')) return 'library';

    // Second Language
    if (name.includes('second language')) return 'second_language';

    // Environmental Studies (Primary)
    if (name.includes('environment')) return 'environmental';

    // Basket subjects (Gr 10-11 electives)
    if (subjectCategory === 'basket') return 'basket';

    // Primary subjects
    if (subjectCategory === 'primary') return 'combined';

    return null;
};

// Get ministry-recommended periods for a subject at a given grade level
const getRecommendedPeriods = (subjectName, subjectCategory) => {
    const level = effectiveGradeLevel.value;
    if (!level || !MINISTRY_PERIODS[level]) return 3; // fallback

    const key = getMinistryKey(subjectName, subjectCategory);
    if (!key) return 2; // fallback for unknown subjects

    const gradeConfig = MINISTRY_PERIODS[level];
    return gradeConfig.subjects[key] ?? 2;
};

// Max periods for the current grade
const maxPeriodsForGrade = computed(() => {
    const level = effectiveGradeLevel.value;
    if (!level || !MINISTRY_PERIODS[level]) return 40;
    return MINISTRY_PERIODS[level].total;
});

// Allocated periods for the grade (total minus non-allocated)
// This is the number of periods that should be filled with actual subjects
const allocatedPeriodsForGrade = computed(() => {
    const level = effectiveGradeLevel.value;
    if (!level || !MINISTRY_PERIODS[level]) return 40;
    const nonAlloc = MINISTRY_PERIODS[level].subjects['non_allocated'] || 0;
    return MINISTRY_PERIODS[level].total - nonAlloc;
});

// Non-allocated periods count for the grade
const nonAllocatedPeriodsForGrade = computed(() => {
    const level = effectiveGradeLevel.value;
    if (!level || !MINISTRY_PERIODS[level]) return 0;
    return MINISTRY_PERIODS[level].subjects['non_allocated'] || 0;
});

// Dynamic Non-Allocated periods count (buffer)
const dynamicNonAllocated = computed(() => {
    const max = maxPeriodsForGrade.value;
    const allocated = totalPeriodsRequested.value;
    // If allocated exceeds standard allocation (e.g. 37), we start eating into non-allocated (3).
    // So remaining non-allocated is max(0, max - allocated).
    // Example: Allocated 37 -> rem 3. Allocated 38 -> rem 2. Allocated 40 -> rem 0.
    return Math.max(0, max - allocated);
});

// Basket names mapping
const BASKET_NAMES = {
    1: { si: 'පළමු කූඩය', en: 'Basket I', color: 'purple' },
    2: { si: 'දෙවන කූඩය', en: 'Basket II', color: 'pink' },
    3: { si: 'තෙවන කූඩය', en: 'Basket III', color: 'cyan' },
};

// Basket info from API (all subjects in each basket)
const basketInfo = computed(() => props.data?.basket_info || {});

// Aesthetic info from API (all aesthetic subjects for Gr 6-9)
const aestheticInfo = computed(() => props.data?.aesthetic_info || null);

// Initialize allocs with period counts
const localAllocations = ref([]);

watch(() => props.data.allocations, (newAllocs) => {
    if (newAllocs) {
        const level = effectiveGradeLevel.value;
        const isBasketGrade = level >= 10 && level <= 11;
        const isAestheticGrade = level >= 6 && level <= 9;

        // Detect dual-language scenario (both Sinhala and Tamil as core subjects)
        // For Grade 10/11: one is first_language (5 periods), the other is second_language (3 periods)
        let secondLangAllocId = null;
        if (isBasketGrade) {
            const langAllocs = newAllocs.filter(a => {
                if (a.subject_category === 'basket') return false;
                const name = (a.subject?.name || '').toLowerCase();
                return (name.includes('sinhala') || name.includes('tamil')) && !name.includes('second');
            });
            if (langAllocs.length >= 2) {
                // The one with lower saved_periods is the second language
                langAllocs.sort((a, b) => (b.saved_periods || 0) - (a.saved_periods || 0));
                secondLangAllocId = langAllocs[1].id; // lower periods = second language
            }
        }

        localAllocations.value = newAllocs.map(a => {
            const isBasketSubject = a.subject_category === 'basket' && isBasketGrade;
            // Aesthetic subjects in Gr 6-9: basket_group 2 subjects are aesthetic
            const isAestheticSubject = a.subject_category === 'basket' && isAestheticGrade && a.basket_group === 2;
            
            let ministryPeriods;
            if (isBasketSubject || isAestheticSubject) {
                ministryPeriods = 3;
            } else if (a.id === secondLangAllocId) {
                // Second language in a dual-language class gets 3, not 5
                ministryPeriods = 3;
            } else {
                ministryPeriods = getRecommendedPeriods(a.subject?.name || '', a.subject_category || '');
            }

            return {
                ...a,
                periods: (isBasketSubject || isAestheticSubject) ? 3 : (a.saved_periods || ministryPeriods),
                ministry_recommended: ministryPeriods,
                is_basket: isBasketSubject,
                is_aesthetic: isAestheticSubject,
                is_second_lang: a.id === secondLangAllocId, // Mark for exclusion from standard count
                basket_group_num: a.basket_group || null,
            };
        });
    }
}, { immediate: true });

// Group allocations for sidebar display
const groupedAllocations = computed(() => {
    const level = effectiveGradeLevel.value;
    const allocs = localAllocations.value;

    // For grades 10-11: Group basket subjects by basket_group
    if (level >= 10 && level <= 11) {
        const core = allocs.filter(a => !a.is_basket);
        const basketAllocs = allocs.filter(a => a.is_basket);

        // Group by basket_group number (1, 2, 3)
        const basketGroups = {};
        basketAllocs.forEach(a => {
            const group = a.basket_group_num || 0;
            if (!basketGroups[group]) {
                basketGroups[group] = {
                    group,
                    name: BASKET_NAMES[group] || { en: `Basket ${group}`, color: 'gray' },
                    allocations: [],
                    periods: 3,
                    allSubjects: basketInfo.value[group]?.subjects || [],
                };
            }
            basketGroups[group].allocations.push(a);
        });

        return { core, basketGroups: Object.values(basketGroups), hasBaskets: basketAllocs.length > 0 };
    }

    // For A/L (12-13): Group by stream
    if (level >= 12) {
        const mainSubjects = allocs.filter(a => ['al_science', 'al_arts', 'al_commerce', 'al_tech'].includes(a.subject_category));
        const common = allocs.filter(a => !['al_science', 'al_arts', 'al_commerce', 'al_tech'].includes(a.subject_category));
        return { core: common, alMainSubjects: mainSubjects, hasBaskets: false, isAL: true };
    }

    // For grades 6-9: Separate aesthetic subjects from core
    if (level >= 6 && level <= 9) {
        const core = allocs.filter(a => !a.is_aesthetic);
        const aestheticAllocs = allocs.filter(a => a.is_aesthetic);

        let aestheticGroup = null;
        if (aestheticAllocs.length > 0) {
            aestheticGroup = {
                group: 'aesthetic',
                name: { en: 'Aesthetic', color: 'pink' },
                allocations: aestheticAllocs,
                periods: 3,
                allSubjects: aestheticInfo.value?.subjects || [],
            };
        }

        return { core, aestheticGroup, hasAesthetic: aestheticAllocs.length > 0, hasBaskets: false };
    }

    // Primary: All subjects are core
    return { core: allocs, basketGroups: [], hasBaskets: false };
});

// Total periods: for baskets/aesthetic, count group as ONE entry (3 periods)
const totalPeriodsRequested = computed(() => {
    const level = effectiveGradeLevel.value;
    const allocs = localAllocations.value;

    if (level >= 10 && level <= 11) {
        // Exclude Second Language from "Allocated" count (it fills the "Non-Allocated" slots)
        const coreTotal = allocs.filter(a => !a.is_basket && !a.is_second_lang).reduce((sum, a) => sum + (a.periods || 0), 0);
        const basketGroupNums = new Set(allocs.filter(a => a.is_basket).map(a => a.basket_group_num));
        const basketTotal = basketGroupNums.size * 3;
        return coreTotal + basketTotal;
    }

    // For Gr 6-9: aesthetic is a group (count as 3, not individual)
    if (level >= 6 && level <= 9) {
        const coreTotal = allocs.filter(a => !a.is_aesthetic).reduce((sum, a) => sum + (a.periods || 0), 0);
        const hasAesthetic = allocs.some(a => a.is_aesthetic);
        return coreTotal + (hasAesthetic ? 3 : 0);
    }

    // For other grades: sum all
    return allocs.reduce((sum, alloc) => sum + (alloc.periods || 0), 0);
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

// Helper: Is this a basket-capable grade?
const isBasketGrade = computed(() => {
    const level = effectiveGradeLevel.value;
    return level >= 10 && level <= 11;
});

// Helper: Is this an aesthetic-group grade (6-9)?
const isAestheticGrade = computed(() => {
    const level = effectiveGradeLevel.value;
    return level >= 6 && level <= 9;
});

// Grid cell border color class
const getGridCellClass = (entry) => {
    if (!entry) return {};

    // Non-Allocated special styling
    if (entry.subject_name === 'Non-Allocated') {
        return { 'border-l-gray-300': true, 'bg-gray-50': true };
    }

    const cat = entry.subject_category;
    const bg = entry.basket_group;

    const level = effectiveGradeLevel.value;

    // Aesthetic subjects in Gr 6-9 - pink border
    if (cat === 'basket' && bg === 2 && level >= 6 && level <= 9) {
        return { 'border-l-pink-500': true };
    }

    // Basket subjects - color by basket group (only in basket grades 10-11)
    if (cat === 'basket' && bg && level >= 10 && level <= 11) {
        return {
            'border-l-purple-500': bg === 1,
            'border-l-pink-500': bg === 2,
            'border-l-cyan-500': bg === 3,
        };
    }
    // A/L subjects
    if (cat?.startsWith('al_')) return { 'border-l-emerald-500': true };
    // Core / default
    return { 'border-l-blue-500': true };
};

// Grid cell tooltip
const getGridCellTitle = (entry) => {
    if (!entry) return '';
    const level = effectiveGradeLevel.value;
    if (entry.subject_category === 'basket' && entry.basket_group && level >= 10 && level <= 11) {
        const basketName = BASKET_NAMES[entry.basket_group]?.en || `Basket ${entry.basket_group}`;
        return `${basketName}: ${entry.subject_name} | Teacher: ${entry.teacher?.name || entry.teacher_name}`;
    }
    return `Subject: ${entry.subject_name} | Teacher: ${entry.teacher?.name || entry.teacher_name}`;
};

const fillNonAllocated = async () => {
    if(!confirm("Fill all remaining empty slots with 'Non-Allocated' (free periods)?")) return;
    loading.value = true;
    try {
        const res = await axios.post(route('timetable.fill-non-allocated'), {
            class_id: props.classId
        });
        alert(`Filled ${res.data.filled} empty slots with Non-Allocated periods.`);
        emit('refresh');
    } catch(e) {
        console.error(e);
        alert("Failed to fill non-allocated periods.");
    } finally {
        loading.value = false;
    }
};

const syncGroupSubjects = async (groupType) => {
    const label = groupType === 'aesthetic' ? 'Aesthetic' : 'Basket';
    if(!confirm(`Sync ${label} subjects to the same time slots across ALL classes in Grade ${effectiveGradeLevel.value}?\n\nThis will use the current class as the source and apply the same time slots to other classes.`)) return;
    loading.value = true;
    try {
        const res = await axios.post(route('timetable.sync-group-subjects'), {
            grade_id: props.gradeId,
            group_type: groupType,
            source_class_id: props.classId
        });
        const data = res.data;
        let msg = data.message || 'Sync complete.';
        if (data.errors && data.errors.length > 0) {
            msg += '\n\nWarnings:\n' + data.errors.join('\n');
        }
        alert(msg);
        emit('refresh');
    } catch(e) {
        console.error(e);
        const msg = e.response?.data?.message || "Failed to sync group subjects.";
        alert(msg);
    } finally {
        loading.value = false;
    }
};

const syncAestheticsGlobally = async () => {
    if(!confirm(`Sync aesthetic subjects to the same time slots across ALL GRADES (6-9)?\n\nThis ensures aesthetic subjects run simultaneously across the entire school, which is typical for these subjects.\n\nNote: This will use the current class's schedule as the source.`)) return;
    loading.value = true;
    try {
        const res = await axios.post(route('timetable.sync-aesthetics-globally'), {
            source_grade_id: props.gradeId,
            source_class_id: props.classId
        });
        const data = res.data;
        let msg = data.message || 'Sync complete.';
        if (data.grade_results) {
            msg += '\n\nResults:\n';
            data.grade_results.forEach(gr => {
                msg += `${gr.grade}: ${gr.synced_classes}/${gr.total_classes} classes synced\n`;
                if (gr.errors && gr.errors.length > 0) {
                    msg += `  Warnings: ${gr.errors.join(', ')}\n`;
                }
            });
        }
        alert(msg);
        emit('refresh');
    } catch(e) {
        console.error(e);
        const msg = e.response?.data?.message || "Failed to sync aesthetics globally.";
        alert(msg);
    } finally {
        loading.value = false;
    }
};

// Slot unavailability popup
const slotPopup = ref(null); // { dayId, periodId, dayName, slotLabel, loading, data }
const showSlotPopup = ref(false);

const onEmptyCellClick = async (day, slot) => {
    if (draggingItem.value) return; // Don't open popup during drag
    slotPopup.value = {
        dayId: day.id,
        periodId: slot.id,
        dayName: day.name,
        slotLabel: `${slot.start_time.slice(0,5)} - ${slot.end_time.slice(0,5)}`,
        loading: true,
        data: null,
    };
    showSlotPopup.value = true;

    try {
        const res = await axios.get(route('timetable.slot-unavailability'), {
            params: { day_id: day.id, period_id: slot.id, class_id: props.classId }
        });
        slotPopup.value.data = res.data;
    } catch (err) {
        console.error('Failed to fetch slot info', err);
        slotPopup.value.data = { unavailable: [], busy: [], total_allocated: 0 };
    } finally {
        slotPopup.value.loading = false;
    }
};

const autoGenerate = async () => {
    const nonAllocCount = dynamicNonAllocated.value;
    const allocCount = allocatedPeriodsForGrade.value;
    const willAutoFill = !allow_over_allocation.value && nonAllocCount > 0;

    const confirmMsg = willAutoFill
        ? `Auto-generate timetable?\n\nThis will:\n1. Fill ${totalPeriodsRequested.value} subject periods (as defined in sidebar)\n2. Auto-fill ${nonAllocCount} Non-Allocated period(s) to reach ${maxPeriodsForGrade.value}/week\n\nTotal: ${totalPeriodsRequested.value} allocated + ${nonAllocCount} non-allocated = ${maxPeriodsForGrade.value}`
        : "Auto-generate timetable? This will use the period counts defined in the sidebar.";

    if(!confirm(confirmMsg)) return;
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
            allow_over_allocation: allow_over_allocation.value,
            auto_fill_non_allocated: willAutoFill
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

const resetToStandard = () => {
    const level = effectiveGradeLevel.value;
    if (!confirm(`Reset all subject period counts to the Ministry Standard (Grade ${level} = ${allocatedPeriodsForGrade.value} allocated periods + ${nonAllocatedPeriodsForGrade.value} non-allocated = ${maxPeriodsForGrade.value})?\n\nReligion(2), First Language(5), Second Language(3), English(5), Mathematics(6), Science(6), History(3), Library(1), Baskets(3 each)`)) return;

    // Grade 10/11 standard: 37 allocated + 3 non-allocated = 40
    if (level !== 10 && level !== 11) return;

    // Standard periods for Grade 10/11 core subjects
    const STANDARD = {
        'religion': 2,
        'first_language': 5,
        'second_language': 3,
        'english': 5,
        'mathematics': 6,
        'science': 6,
        'history': 3,
        'library': 1,
    };

    // Detect first language vs second language
    // Find all Sinhala/Tamil allocations that are core (not basket)
    const langAllocs = localAllocations.value.filter(a => {
        if (a.is_basket || a.is_aesthetic) return false;
        const name = (a.subject?.name || '').toLowerCase();
        return (name.includes('sinhala') || name.includes('tamil')) && !name.includes('second');
    });

    // The one with higher current periods (or first in list) is first language
    let firstLangId = null;
    let secondLangId = null;
    if (langAllocs.length >= 2) {
        // Sort by current periods descending - highest is first language
        langAllocs.sort((a, b) => (b.periods || 0) - (a.periods || 0));
        firstLangId = langAllocs[0].id;
        secondLangId = langAllocs[1].id;
    } else if (langAllocs.length === 1) {
        firstLangId = langAllocs[0].id;
    }

    localAllocations.value = localAllocations.value.map(alloc => {
        // Basket subjects stay at 3 (group-level)
        if (alloc.is_basket || alloc.is_aesthetic) {
            return { ...alloc, periods: 3 };
        }

        const name = (alloc.subject?.name || '').toLowerCase();

        // Handle first lang vs second lang explicitly
        if (alloc.id === firstLangId) return { ...alloc, periods: STANDARD.first_language };
        if (alloc.id === secondLangId) return { ...alloc, periods: STANDARD.second_language };

        // Map other subjects
        if (['buddhism', 'hinduism', 'islam', 'christianity', 'catholicism', 'religion', 'agama'].some(k => name.includes(k)))
            return { ...alloc, periods: STANDARD.religion };
        if (name.includes('english') && !name.includes('literature') && !name.includes('general'))
            return { ...alloc, periods: STANDARD.english };
        if (name.includes('math'))
            return { ...alloc, periods: STANDARD.mathematics };
        if (name.includes('science') && !name.includes('health') && !name.includes('politic'))
            return { ...alloc, periods: STANDARD.science };
        if (name.includes('history') || name.includes('ithihaasaya'))
            return { ...alloc, periods: STANDARD.history };
        if (name.includes('library'))
            return { ...alloc, periods: STANDARD.library };
        
        // Unknown core subject: keep current periods
        return alloc;
    });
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
                    <!-- Ministry Standard Info -->
                    <div v-if="effectiveGradeLevel" class="mt-2 text-[10px] text-gray-500 bg-blue-50 border border-blue-100 rounded px-2 py-1">
                        <span class="font-bold text-blue-700">Grade {{ effectiveGradeLevel }}</span> -
                        Ministry Standard:
                        <span class="font-bold text-blue-600">{{ maxPeriodsForGrade }} periods/week</span>
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto p-3 space-y-2 scroller">

                    <!-- ========== BASKET SUBJECTS SECTION (Grades 10-11) ========== -->
                    <template v-if="groupedAllocations.hasBaskets">
                        <div class="mb-2">
                            <div class="text-[10px] font-bold text-purple-700 uppercase tracking-wider mb-1.5 px-1 flex items-center">
                                <span class="w-2 h-2 bg-purple-500 rounded-full mr-1.5"></span>
                                Basket Subjects (3 x 3 = 9 periods)
                            </div>
                            <div class="bg-purple-50 border border-purple-100 rounded-lg p-1.5 mb-2 text-[9px] text-purple-600">
                                Each basket = 3 periods
                            </div>

                            <!-- Each Basket Group -->
                            <div v-for="bg in groupedAllocations.basketGroups" :key="'basket-' + bg.group"
                                class="mb-2.5 border rounded-lg overflow-hidden"
                                :class="{
                                    'border-purple-200': bg.group === 1,
                                    'border-pink-200': bg.group === 2,
                                    'border-cyan-200': bg.group === 3,
                                }"
                            >
                                <!-- Basket Header (draggable - drags the first allocation in this group) -->
                                <div
                                    draggable="true"
                                    @dragstart="onDragStart($event, bg.allocations[0])"
                                    class="px-3 py-2 cursor-grab flex items-center justify-between"
                                    :class="{
                                        'bg-purple-50': bg.group === 1,
                                        'bg-pink-50': bg.group === 2,
                                        'bg-cyan-50': bg.group === 3,
                                    }"
                                >
                                    <div>
                                        <span class="font-bold text-sm"
                                            :class="{
                                                'text-purple-800': bg.group === 1,
                                                'text-pink-800': bg.group === 2,
                                                'text-cyan-800': bg.group === 3,
                                            }">
                                            {{ bg.name.en }}
                                        </span>
                                    </div>
                                    <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-white shadow-sm"
                                        :class="{
                                            'text-purple-700': bg.group === 1,
                                            'text-pink-700': bg.group === 2,
                                            'text-cyan-700': bg.group === 3,
                                        }">
                                        {{ bg.periods }} P
                                    </span>
                                </div>

                                <!-- Assigned subject for this class -->
                                <div class="px-3 py-1.5 bg-white border-t"
                                    :class="{
                                        'border-purple-100': bg.group === 1,
                                        'border-pink-100': bg.group === 2,
                                        'border-cyan-100': bg.group === 3,
                                    }">
                                    <div v-for="alloc in bg.allocations" :key="alloc.id" class="flex items-center justify-between py-0.5">
                                        <div class="min-w-0 flex-1">
                                            <span class="text-[10px] font-bold text-gray-700">{{ alloc.subject?.name }}</span>
                                            <span class="text-[9px] text-gray-400 ml-1">- {{ alloc.teacher?.name }}</span>
                                        </div>
                                        <span class="text-[9px] font-bold px-1 py-0.5 rounded border ml-1"
                                            :class="{
                                                'bg-green-50 text-green-700 border-green-200': (alloc.teacher_total_load || 0) < 35,
                                                'bg-orange-50 text-orange-700 border-orange-200': (alloc.teacher_total_load || 0) >= 35,
                                                'bg-red-50 text-red-700 border-red-200': (alloc.teacher_total_load || 0) > 40,
                                            }" :title="'Teacher total: ' + (alloc.teacher_total_load || 0)">
                                            {{ alloc.teacher_total_load || 0 }}
                                        </span>
                                    </div>
                                </div>

                                <!-- All subjects in this basket (expandable info) -->
                                <details v-if="bg.allSubjects.length > 0" class="bg-gray-50 border-t border-gray-100">
                                    <summary class="px-3 py-1 text-[9px] text-gray-400 cursor-pointer hover:text-gray-600">
                                        All subjects in this basket ({{ bg.allSubjects.length }})
                                    </summary>
                                    <div class="px-3 pb-1.5 text-[9px] text-gray-500 columns-2 gap-1">
                                        <div v-for="s in bg.allSubjects" :key="s.id" class="truncate">{{ s.name }}</div>
                                    </div>
                                </details>
                            </div>

                            <!-- Sync baskets across grade button -->
                            <button
                                @click="syncGroupSubjects('basket')"
                                :disabled="loading"
                                class="w-full px-3 py-1.5 text-[10px] font-bold text-purple-700 bg-purple-50 border border-purple-200 rounded-lg hover:bg-purple-100 transition-colors flex items-center justify-center gap-1 disabled:opacity-50 mt-1"
                            >
                                <ArrowPathIcon class="w-3 h-3" />
                                Sync Baskets across Grade {{ effectiveGradeLevel }}
                            </button>
                        </div>
                        <hr class="border-gray-200 my-2"/>
                    </template>

                    <!-- ========== AESTHETIC SUBJECT SECTION (Grades 6-9) ========== -->
                    <template v-if="groupedAllocations.hasAesthetic">
                        <div class="mb-2">
                            <div class="text-[10px] font-bold text-pink-700 uppercase tracking-wider mb-1.5 px-1 flex items-center">
                                <span class="w-2 h-2 bg-pink-500 rounded-full mr-1.5"></span>
                                Aesthetic Subject (3 periods)
                            </div>

                            <div class="mb-2.5 border border-pink-200 rounded-lg overflow-hidden">
                                <!-- Aesthetic Header (draggable) -->
                                <div
                                    draggable="true"
                                    @dragstart="onDragStart($event, groupedAllocations.aestheticGroup.allocations[0])"
                                    class="px-3 py-2 cursor-grab flex items-center justify-between bg-pink-50"
                                >
                                    <div>
                                        <span class="font-bold text-sm text-pink-800">Aesthetic</span>
                                    </div>
                                    <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-white shadow-sm text-pink-700">
                                        {{ groupedAllocations.aestheticGroup.periods }} P
                                    </span>
                                </div>

                                <!-- Assigned aesthetic subject for this class -->
                                <div class="px-3 py-1.5 bg-white border-t border-pink-100">
                                    <div v-for="alloc in groupedAllocations.aestheticGroup.allocations" :key="alloc.id" class="flex items-center justify-between py-0.5">
                                        <div class="min-w-0 flex-1">
                                            <span class="text-[10px] font-bold text-gray-700">{{ alloc.subject?.name }}</span>
                                            <span class="text-[9px] text-gray-400 ml-1">- {{ alloc.teacher?.name }}</span>
                                        </div>
                                        <span class="text-[9px] font-bold px-1 py-0.5 rounded border ml-1"
                                            :class="{
                                                'bg-green-50 text-green-700 border-green-200': (alloc.teacher_total_load || 0) < 35,
                                                'bg-orange-50 text-orange-700 border-orange-200': (alloc.teacher_total_load || 0) >= 35,
                                                'bg-red-50 text-red-700 border-red-200': (alloc.teacher_total_load || 0) > 40,
                                            }" :title="'Teacher total: ' + (alloc.teacher_total_load || 0)">
                                            {{ alloc.teacher_total_load || 0 }}
                                        </span>
                                    </div>
                                </div>

                                <!-- All aesthetic subjects (expandable info) -->
                                <details v-if="groupedAllocations.aestheticGroup.allSubjects.length > 0" class="bg-gray-50 border-t border-gray-100">
                                    <summary class="px-3 py-1 text-[9px] text-gray-400 cursor-pointer hover:text-gray-600">
                                        All aesthetic subjects ({{ groupedAllocations.aestheticGroup.allSubjects.length }})
                                    </summary>
                                    <div class="px-3 pb-1.5 text-[9px] text-gray-500 columns-2 gap-1">
                                        <div v-for="s in groupedAllocations.aestheticGroup.allSubjects" :key="s.id" class="truncate">{{ s.name }}</div>
                                    </div>
                                </details>

                                <!-- Sync across grade button -->
                                <button
                                    @click="syncGroupSubjects('aesthetic')"
                                    :disabled="loading"
                                    class="w-full px-3 py-1.5 text-[10px] font-bold text-pink-700 bg-pink-50 border-t border-pink-100 hover:bg-pink-100 transition-colors flex items-center justify-center gap-1 disabled:opacity-50"
                                >
                                    <ArrowPathIcon class="w-3 h-3" />
                                    Sync Aesthetic across Grade {{ effectiveGradeLevel }}
                                </button>
                                
                                <!-- Cross-grade sync button (ALL grades 6-9) -->
                                <button
                                    @click="syncAestheticsGlobally()"
                                    :disabled="loading"
                                    class="w-full px-3 py-1.5 text-[10px] font-bold text-purple-700 bg-purple-50 border-t border-pink-100 hover:bg-purple-100 transition-colors flex items-center justify-center gap-1 disabled:opacity-50"
                                    title="Sync aesthetic subjects to run at the same time across ALL grades (6-9)"
                                >
                                    <Square2StackIcon class="w-3 h-3" />
                                    Sync Across ALL Grades (6-9)
                                </button>
                            </div>
                        </div>
                        <hr class="border-gray-200 my-2"/>
                    </template>

                    <!-- ========== A/L MAIN SUBJECTS (Grades 12-13) ========== -->
                    <template v-if="groupedAllocations.isAL && groupedAllocations.alMainSubjects?.length > 0">
                        <div class="mb-2">
                            <div class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider mb-1.5 px-1 flex items-center">
                                <span class="w-2 h-2 bg-emerald-500 rounded-full mr-1.5"></span>
                                Main Subjects (3 x 10 = 30 periods)
                            </div>
                            <div v-for="alloc in groupedAllocations.alMainSubjects" :key="alloc.id"
                                draggable="true" @dragstart="onDragStart($event, alloc)"
                                class="p-2 mb-1.5 bg-white border border-gray-200 rounded-lg cursor-grab hover:shadow-md hover:border-green-300 transition-all group relative border-l-4 border-l-emerald-500 flex items-center gap-2"
                                :class="[draggingItem?.id === alloc.id ? 'opacity-50' : '']"
                            >
                                <div class="flex-1 min-w-0">
                                    <div class="flex justify-between items-center mb-1">
                                        <span class="font-bold text-gray-800 text-xs truncate" :title="alloc.subject?.name">{{ alloc.subject?.name }}</span>
                                    </div>
                                    <div class="flex justify-between items-center mt-1">
                                        <span class="text-[10px] bg-gray-100 text-gray-600 px-1.5 py-0.5 rounded-full block w-fit truncate max-w-[120px]">{{ alloc.teacher?.name }}</span>
                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded border ml-1" :class="{'bg-green-50 text-green-700 border-green-200': (alloc.teacher_total_load || 0) < 35, 'bg-orange-50 text-orange-700 border-orange-200': (alloc.teacher_total_load || 0) >= 35 && (alloc.teacher_total_load || 0) <= 40, 'bg-red-50 text-red-700 border-red-200': (alloc.teacher_total_load || 0) > 40}">{{ alloc.teacher_total_load || 0 }}</span>
                                    </div>
                                </div>
                                <div class="flex flex-col items-center">
                                    <label class="text-[9px] text-gray-400 font-bold uppercase">Periods</label>
                                    <input type="number" v-model.number="alloc.periods" min="1" max="15" class="w-10 h-7 text-center text-xs font-bold border-gray-200 rounded bg-gray-50 focus:ring-1 focus:ring-green-500 p-0" @mousedown.stop />
                                    <span class="text-[8px] text-blue-500 font-bold mt-0.5">rec: 10</span>
                                </div>
                            </div>
                        </div>
                        <hr class="border-gray-200 my-2"/>
                    </template>

                    <!-- ========== CORE / MANDATORY SUBJECTS ========== -->
                    <div v-if="groupedAllocations.core.length > 0">
                        <div class="text-[10px] font-bold text-blue-700 uppercase tracking-wider mb-1.5 px-1 flex items-center">
                            <span class="w-2 h-2 bg-blue-500 rounded-full mr-1.5"></span>
                            {{ groupedAllocations.isAL ? 'Common Subjects' : (groupedAllocations.hasBaskets || groupedAllocations.hasAesthetic ? 'Core Subjects' : 'Subjects') }}
                        </div>
                    </div>

                    <div
                        v-for="alloc in groupedAllocations.core"
                        :key="alloc.id"
                        draggable="true"
                        @dragstart="onDragStart($event, alloc)"
                        class="p-2 bg-white border border-gray-200 rounded-lg cursor-grab hover:shadow-md hover:border-green-300 transition-all group relative border-l-4 flex items-center gap-2"
                         :class="[
                             draggingItem?.id === alloc.id ? 'opacity-50' : '',
                             alloc.subject_category?.startsWith('al_') ? 'border-l-emerald-500' : 'border-l-blue-400'
                         ]"
                    >
                        <div class="flex-1 min-w-0">
                            <div class="flex justify-between items-center mb-1">
                                <span class="font-bold text-gray-800 text-xs truncate" :title="alloc.subject?.name">{{ alloc.subject?.name }}</span>
                            </div>
                            <div class="flex justify-between items-center mt-1">
                                <span class="text-[10px] bg-gray-100 text-gray-600 px-1.5 py-0.5 rounded-full block w-fit truncate max-w-[120px]">
                                    {{ alloc.teacher?.name }}
                                </span>

                                <!-- Status Badge (If Generated) -->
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
                                max="15"
                                class="w-10 h-7 text-center text-xs font-bold border-gray-200 rounded bg-gray-50 focus:ring-1 focus:ring-green-500 p-0"
                                @mousedown.stop
                            />
                            <span v-if="alloc.ministry_recommended" class="text-[8px] text-blue-500 font-bold mt-0.5">rec: {{ alloc.ministry_recommended }}</span>
                        </div>
                    </div>
                </div>

                <!-- Footer: Period Counter & Actions (compact) -->
                <div class="p-2 border-t border-gray-100 bg-gray-50 flex flex-col gap-1.5 sticky bottom-0 z-10">

                    <div class="flex flex-col gap-1 bg-white px-2 py-1.5 rounded-lg border border-gray-100 shadow-sm">
                        <div class="flex justify-between items-center text-xs font-bold">
                            <span class="text-gray-600">Allocated:</span>
                            <div class="flex items-center gap-2">
                                <span :class="totalPeriodsRequested > maxPeriodsForGrade ? 'text-red-600' : (totalPeriodsRequested === maxPeriodsForGrade || totalPeriodsRequested === allocatedPeriodsForGrade) ? 'text-green-600' : 'text-orange-600'">
                                    {{ totalPeriodsRequested }} / {{ allocatedPeriodsForGrade }}
                                    <span v-if="totalPeriodsRequested < allocatedPeriodsForGrade" class="text-[9px] text-gray-400 font-normal ml-1">({{ allocatedPeriodsForGrade - totalPeriodsRequested }} remaining)</span>
                                </span>
                                <button
                                    v-if="totalPeriodsRequested !== allocatedPeriodsForGrade && (effectiveGradeLevel === 10 || effectiveGradeLevel === 11)"
                                    @click="resetToStandard"
                                    class="text-[9px] underline text-blue-600 hover:text-blue-800"
                                    :title="`Reset all period counts to Ministry Standard (${allocatedPeriodsForGrade} allocations)`"
                                >
                                    Reset to Std
                                </button>
                            </div>
                        </div>
                        <div v-if="dynamicNonAllocated > 0" class="flex justify-between items-center text-[10px] text-gray-500">
                            <span>Non-Allocated:</span>
                            <span class="font-bold">{{ dynamicNonAllocated }} period{{ dynamicNonAllocated !== 1 ? 's' : '' }} (Used by Second Language or Free)</span>
                        </div>
                        <div class="flex justify-between items-center text-[10px] text-gray-400 border-t border-gray-50 pt-0.5">
                            <span>Weekly Total:</span>
                            <span class="font-bold" :class="{'text-red-500': totalPeriodsRequested > maxPeriodsForGrade}">
                                {{ totalPeriodsRequested + dynamicNonAllocated }} / {{ maxPeriodsForGrade }}
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                            <input type="checkbox" v-model="allow_over_allocation" class="sr-only peer">
                            <div class="w-8 h-4 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-green-600"></div>
                            <span class="ml-1 text-[10px] font-bold text-gray-500" title="If checked, remaining empty slots will be filled with random subjects (over-allocation). Leave unchecked to use 'Fill Non-Allocated' button instead.">Over-Allocate</span>
                        </label>
                        <button
                            @click="autoGenerate"
                            :disabled="loading || totalPeriodsRequested > maxPeriodsForGrade"
                            class="flex-1 py-1.5 px-2 bg-[#2d5a2d] hover:bg-[#244824] text-white rounded-lg text-xs font-bold shadow-sm transition-all flex items-center justify-center disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <ArrowPathIcon class="w-3.5 h-3.5 mr-1" :class="{'animate-spin': loading}" />
                            {{ totalPeriodsRequested > maxPeriodsForGrade ? 'Over Capacity' : 'Generate' }}
                        </button>
                    </div>

                    <!-- Fill Non-Allocated button -->
                    <button
                        @click="fillNonAllocated"
                        :disabled="loading"
                        class="w-full py-1.5 px-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-[11px] font-bold shadow-sm transition-all flex items-center justify-center disabled:opacity-50 disabled:cursor-not-allowed ring-1 ring-gray-200"
                    >
                        <CalendarIcon class="w-3.5 h-3.5 mr-1 text-gray-500" />
                        Fill Non-Allocated
                    </button>

                    <!-- Print Menu (compact) -->
                    <Menu as="div" class="relative inline-block text-left w-full">
                      <MenuButton class="inline-flex w-full justify-center items-center gap-x-1 rounded-md bg-white px-2 py-1 text-[11px] font-bold text-gray-600 ring-1 ring-inset ring-gray-200 hover:bg-gray-50">
                        <PrinterIcon class="h-3.5 w-3.5 text-gray-400" aria-hidden="true" />
                        Print
                        <ChevronDownIcon class="h-3.5 w-3.5 text-gray-400" aria-hidden="true" />
                      </MenuButton>
                      <transition enter-active-class="transition ease-out duration-100" enter-from-class="transform opacity-0 scale-95" enter-to-class="transform opacity-100 scale-100" leave-active-class="transition ease-in duration-75" leave-from-class="transform opacity-100 scale-100" leave-to-class="transform opacity-0 scale-95">
                        <MenuItems class="absolute right-0 bottom-full mb-1 z-50 w-56 origin-bottom-right divide-y divide-gray-100 rounded-md bg-white shadow-xl ring-1 ring-black ring-opacity-5 focus:outline-none">
                          <div class="py-1">
                            <MenuItem v-slot="{ active }">
                              <a :href="route('timetable.print-view', { mode: 'single', id: classId })" target="_blank"
                                :class="[active ? 'bg-gray-100 text-gray-900' : 'text-gray-700', 'group flex items-center px-3 py-2 text-xs font-medium']">
                                <DocumentDuplicateIcon class="mr-2 h-4 w-4 text-indigo-500" aria-hidden="true" />
                                Print This Class ({{ className }})
                              </a>
                            </MenuItem>
                          </div>
                          <div class="py-1" v-if="gradeName">
                            <MenuItem v-slot="{ active }">
                              <a :href="gradeId ? route('timetable.print-view', { mode: 'grade', id: gradeId }) : '#'" target="_blank"
                                :class="[active ? 'bg-gray-100 text-gray-900' : 'text-gray-700', 'group flex items-center px-3 py-2 text-xs font-medium', !gradeId ? 'opacity-50 cursor-not-allowed' : '']">
                                <Square2StackIcon class="mr-2 h-4 w-4 text-green-500" aria-hidden="true" />
                                Print All Grade {{ gradeName }}
                              </a>
                            </MenuItem>
                          </div>
                          <div class="py-1">
                            <MenuItem v-slot="{ active }">
                              <a :href="route('timetable.print-view', { mode: 'all' })" target="_blank"
                                :class="[active ? 'bg-gray-100 text-gray-900' : 'text-gray-700', 'group flex items-center px-3 py-2 text-xs font-medium']">
                                <BuildingLibraryIcon class="mr-2 h-4 w-4 text-orange-500" aria-hidden="true" />
                                Print Entire School
                              </a>
                            </MenuItem>
                          </div>
                        </MenuItems>
                      </transition>
                    </Menu>

                    <div v-if="totalPeriodsRequested > maxPeriodsForGrade" class="text-[9px] text-center text-red-500 font-bold">
                        Reduce to {{ maxPeriodsForGrade }} max periods (Standard: {{ allocatedPeriodsForGrade }} + Second Lang/Free)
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
                                            :class="getGridCellClass(gridMap[day.id][slot.id])"
                                            :title="getGridCellTitle(gridMap[day.id][slot.id])"
                                        >
                                            <div class="flex justify-between items-start">
                                                <div class="min-w-0">
                                                    <!-- For aesthetic subjects in Grades 6-9: Show "Aesthetic" -->
                                                    <template v-if="isAestheticGrade && gridMap[day.id][slot.id].subject_category === 'basket' && gridMap[day.id][slot.id].basket_group === 2">
                                                        <span class="text-xs font-bold line-clamp-2 leading-tight block text-pink-800">
                                                            Aesthetic
                                                        </span>
                                                        <span class="text-[8px] font-bold mt-0.5 inline-block px-1 py-0 rounded bg-pink-100 text-pink-600">
                                                            Aesthetic
                                                        </span>
                                                    </template>
                                                    <!-- For basket subjects in Grades 10-11: Show BASKET NAME -->
                                                    <template v-else-if="isBasketGrade && gridMap[day.id][slot.id].subject_category === 'basket' && gridMap[day.id][slot.id].basket_group">
                                                        <span class="text-xs font-bold line-clamp-2 leading-tight block"
                                                            :class="{
                                                                'text-purple-800': gridMap[day.id][slot.id].basket_group === 1,
                                                                'text-pink-800': gridMap[day.id][slot.id].basket_group === 2,
                                                                'text-cyan-800': gridMap[day.id][slot.id].basket_group === 3,
                                                            }">
                                                            {{ BASKET_NAMES[gridMap[day.id][slot.id].basket_group]?.en || 'Basket' }}
                                                        </span>
                                                        <span class="text-[8px] font-bold mt-0.5 inline-block px-1 py-0 rounded"
                                                            :class="{
                                                                'bg-purple-100 text-purple-600': gridMap[day.id][slot.id].basket_group === 1,
                                                                'bg-pink-100 text-pink-600': gridMap[day.id][slot.id].basket_group === 2,
                                                                'bg-cyan-100 text-cyan-600': gridMap[day.id][slot.id].basket_group === 3,
                                                            }">
                                                            {{ BASKET_NAMES[gridMap[day.id][slot.id].basket_group]?.en }}
                                                        </span>
                                                    </template>
                                                    <!-- Normal subject name -->
                                                    <template v-else>
                                                        <span class="text-xs font-bold line-clamp-2 leading-tight block"
                                                            :class="gridMap[day.id][slot.id].subject_name ? 'text-gray-800' : 'text-red-400 italic'">
                                                            {{ gridMap[day.id][slot.id].subject_name || '(No Subject)' }}
                                                        </span>
                                                    </template>
                                                </div>
                                                <button @click="removeEntry(gridMap[day.id][slot.id])" class="opacity-0 group-hover:opacity-100 text-red-500 hover:bg-red-50 rounded p-0.5 flex-shrink-0 ml-1">
                                                    <TrashIcon class="w-3 h-3"/>
                                                </button>
                                            </div>
                                            <div class="mt-1 text-[10px] text-gray-500 truncate opacity-80 font-medium">
                                                 <!-- For aesthetic (Gr 6-9): show actual subject name -->
                                                 <template v-if="isAestheticGrade && gridMap[day.id][slot.id].subject_category === 'basket' && gridMap[day.id][slot.id].basket_group === 2">
                                                     {{ gridMap[day.id][slot.id].subject_name }}
                                                 </template>
                                                 <!-- For baskets (Gr 10-11): show actual subject name -->
                                                 <template v-else-if="isBasketGrade && gridMap[day.id][slot.id].subject_category === 'basket' && gridMap[day.id][slot.id].basket_group">
                                                     {{ gridMap[day.id][slot.id].subject_name }}
                                                 </template>
                                                 <template v-else>
                                                     {{ gridMap[day.id][slot.id].teacher?.name || gridMap[day.id][slot.id].teacher_name }}
                                                 </template>
                                            </div>
                                        </div>

                                        <div v-else
                                            @click="onEmptyCellClick(day, slot)"
                                            class="h-full w-full flex items-center justify-center cursor-pointer rounded-lg transition-all"
                                            :class="draggingItem ? 'opacity-100 bg-green-50/30 border-2 border-dashed border-green-200' : 'opacity-0 hover:opacity-100 hover:bg-gray-50'"
                                        >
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

    <!-- Slot Unavailability Popup -->
    <Teleport to="body">
        <div v-if="showSlotPopup && slotPopup" class="fixed inset-0 z-50 flex items-center justify-center bg-black/30" @click.self="showSlotPopup = false">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-md mx-4 overflow-hidden">
                <div class="bg-gray-50 px-5 py-3 border-b flex items-center justify-between">
                    <div>
                        <h3 class="font-bold text-gray-800 text-sm">Slot Info</h3>
                        <p class="text-xs text-gray-500">{{ slotPopup.dayName }} | {{ slotPopup.slotLabel }}</p>
                    </div>
                    <button @click="showSlotPopup = false" class="text-gray-400 hover:text-gray-600">
                        <XCircleIcon class="w-5 h-5" />
                    </button>
                </div>

                <div class="p-5">
                    <div v-if="slotPopup.loading" class="flex items-center justify-center py-6">
                        <div class="animate-spin rounded-full h-6 w-6 border-b-2 border-[#2d5a2d]"></div>
                    </div>

                    <template v-else-if="slotPopup.data">
                        <!-- Unavailable teachers (hard constraint) -->
                        <div v-if="slotPopup.data.unavailable.length > 0" class="mb-4">
                            <h4 class="text-xs font-bold text-red-700 uppercase tracking-wider mb-2 flex items-center gap-1">
                                <span class="w-2 h-2 bg-red-500 rounded-full"></span>
                                Unavailable Teachers ({{ slotPopup.data.unavailable.length }})
                            </h4>
                            <div class="space-y-1.5">
                                <div v-for="t in slotPopup.data.unavailable" :key="'u-' + t.teacher_id"
                                    class="flex items-center justify-between px-3 py-2 bg-red-50 border border-red-100 rounded-lg text-xs">
                                    <div>
                                        <span class="font-bold text-gray-800">{{ t.teacher_name }}</span>
                                        <span v-if="t.designation" class="text-gray-400 ml-1">{{ t.designation }}</span>
                                    </div>
                                    <span v-if="t.reason" class="text-red-600 text-[10px] font-medium">{{ t.reason }}</span>
                                    <span v-else class="text-red-500 text-[10px]">Blocked</span>
                                </div>
                            </div>
                        </div>

                        <!-- Busy teachers (in other classes) -->
                        <div v-if="slotPopup.data.busy.length > 0" class="mb-4">
                            <h4 class="text-xs font-bold text-orange-700 uppercase tracking-wider mb-2 flex items-center gap-1">
                                <span class="w-2 h-2 bg-orange-500 rounded-full"></span>
                                Busy in Other Classes ({{ slotPopup.data.busy.length }})
                            </h4>
                            <div class="space-y-1.5">
                                <div v-for="t in slotPopup.data.busy" :key="'b-' + t.teacher_id"
                                    class="flex items-center justify-between px-3 py-2 bg-orange-50 border border-orange-100 rounded-lg text-xs">
                                    <span class="font-bold text-gray-800">{{ t.teacher_name }}</span>
                                    <span class="text-orange-600 text-[10px] font-medium">Teaching {{ t.class_name }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Summary -->
                        <div v-if="slotPopup.data.unavailable.length === 0 && slotPopup.data.busy.length === 0"
                            class="text-center py-4 text-sm text-green-700">
                            All {{ slotPopup.data.total_allocated }} allocated teachers are available for this slot.
                        </div>
                        <div v-else class="text-xs text-gray-500 text-center pt-2 border-t">
                            {{ slotPopup.data.total_allocated - slotPopup.data.unavailable.length - slotPopup.data.busy.length }} of {{ slotPopup.data.total_allocated }} allocated teachers available
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </Teleport>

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
