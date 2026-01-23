<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';

const props = defineProps({
    teachers: {
        type: Array,
        default: () => []
    },
    targetSubject: {
        type: String,
        default: ''
    },
    modelValue: {
        type: [Number, String, null],
        default: null
    }
});

const emit = defineEmits(['update:modelValue']);

const isOpen = ref(false);
const searchQuery = ref('');
const dropdownRef = ref(null);

// Close dropdown on click outside
const closeOnClickOutside = (e) => {
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        isOpen.value = false;
    }
};

onMounted(() => document.addEventListener('click', closeOnClickOutside));
onUnmounted(() => document.removeEventListener('click', closeOnClickOutside));

// Initialize Selected Teacher Name
const selectedName = computed(() => {
    const t = props.teachers.find(t => t.id === props.modelValue);
    return t ? `${t.full_name} [${t.allocations_count || 0}]` : '';
});

// Smart Sorting Logic
const filteredTeachers = computed(() => {
    let list = props.teachers;

    // 1. Filter by Search Query
    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(t => 
            t.full_name.toLowerCase().includes(q) || 
            t.employee_id.toLowerCase().includes(q)
        );
    }

    // 2. Sort: Recommended First
    return list.sort((a, b) => {
        const aHasSubject = a.subject && JSON.stringify(a.subject).includes(props.targetSubject);
        const bHasSubject = b.subject && JSON.stringify(b.subject).includes(props.targetSubject);
        
        if (aHasSubject && !bHasSubject) return -1;
        if (!aHasSubject && bHasSubject) return 1;
        
        // Secondary Sort: Allocation Count (Ascending - Balance load)
        const aCount = a.allocations_count || 0;
        const bCount = b.allocations_count || 0;
        return aCount - bCount;
    });
});

const selectTeacher = (teacher) => {
    emit('update:modelValue', teacher.id);
    searchQuery.value = '';
    isOpen.value = false;
};

const clearSelection = () => {
    emit('update:modelValue', null);
    searchQuery.value = '';
};

const hasSubject = (teacher) => {
    if (!teacher.subject) return false;
    // Handle both JSON string or Array
    const subStr = typeof teacher.subject === 'string' ? teacher.subject : JSON.stringify(teacher.subject);
    return subStr.includes(props.targetSubject);
};
</script>

<template>
    <div class="relative w-full" ref="dropdownRef">
        <!-- Input Display -->
        <div 
            @click="isOpen = !isOpen" 
            class="relative w-full bg-gray-50 border rounded-lg cursor-text transition-colors flex items-center min-h-[42px]"
            :class="isOpen ? 'border-[#2c5f2d] ring-1 ring-[#2c5f2d]' : 'border-gray-300 hover:border-gray-400'"
        >
            <!-- Rendered Value or Placeholder -->
            <div v-if="!isOpen && modelValue" class="px-3 py-2 text-sm font-bold text-gray-800 flex-1 truncate">
                {{ selectedName }}
            </div>
            <input 
                v-else
                ref="searchInput"
                type="text"
                v-model="searchQuery"
                class="w-full bg-transparent border-none focus:ring-0 text-sm px-3 py-2"
                :placeholder="modelValue ? selectedName : 'Select Teacher...'"
                autocomplete="off"
            >

            <!-- Clear Button -->
            <button v-if="modelValue" @click.stop="clearSelection" class="p-1 text-gray-400 hover:text-red-500 mr-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            
            <!-- Chevron -->
            <div class="pr-2 text-gray-400 pointer-events-none">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
            </div>
        </div>

        <!-- Dropdown List -->
        <div v-show="isOpen" class="absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-xl max-h-64 overflow-y-auto">
            <div v-if="filteredTeachers.length === 0" class="p-3 text-xs text-gray-500 text-center">No Result Found</div>
            
            <ul v-else class="divide-y divide-gray-100">
                <li 
                    v-for="(teacher, index) in filteredTeachers" 
                    :key="teacher.id"
                    @click="selectTeacher(teacher)"
                    class="px-4 py-2 hover:bg-green-50 cursor-pointer transition-colors"
                >
                    <!-- Header Separator for Search Logic -->
                    <div v-if="index === 0 && hasSubject(teacher)" class="xs-label mb-1 text-[10px] font-bold text-[#2c5f2d] uppercase tracking-wider">
                        Recommended 🌟
                    </div>
                     <div v-if="index > 0 && !hasSubject(teacher) && hasSubject(filteredTeachers[index-1])" class="xs-label mt-2 mb-1 text-[10px] font-bold text-gray-400 uppercase tracking-wider border-t border-gray-100 pt-1">
                        Others
                    </div>

                    <div class="flex justify-between items-center">
                        <div>
                            <div class="text-sm font-bold text-gray-800" :class="{'text-[#2c5f2d]': hasSubject(teacher)}">
                                {{ teacher.full_name }}
                            </div>
                            <div class="text-xs text-gray-500 font-mono">{{ teacher.employee_id }}</div>
                        </div>
                        
                        <!-- Allocation Badge -->
                        <div class="flex items-center gap-1">
                            <span 
                                class="px-1.5 py-0.5 rounded text-[10px] font-bold border"
                                :class="teacher.allocations_count > 4 ? 'bg-red-50 text-red-600 border-red-100' : 'bg-green-50 text-green-600 border-green-100'"
                            >
                                {{ teacher.allocations_count }} Classes
                            </span>
                        </div>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
