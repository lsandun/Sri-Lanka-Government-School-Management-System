<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, watch, nextTick, computed, onMounted, onUnmounted } from 'vue';

const props = defineProps({
    teacher: Object,
    existingSubjects: Array,
    existingGrades: Array,
});

const form = useForm({
    title: props.teacher.title || 'Mr.',
    full_name: props.teacher.full_name || '',
    nic: props.teacher.nic || '',
    gender: props.teacher.gender || 'Male',
    dob: props.teacher.dob || '',
    address: props.teacher.address || '',
    phone: props.teacher.phone || '',
    email: props.teacher.email || '',

    employee_id: props.teacher.employee_id || '',
    emp_number: props.teacher.emp_number || '', // Official Government Emp Number
    epf_no: props.teacher.epf_no || '',
    teacher_reg_no: props.teacher.teacher_reg_no || '',
    salary_increment_date: props.teacher.salary_increment_date || '',
    designation: props.teacher.designation || 'Teacher',
    service_grade: props.teacher.service_grade || 'Class 3-I',
    subject: props.teacher.subject || [], // Array for Multi-Select

    appointment_date: props.teacher.appointment_date || '',
    date_joined_school: props.teacher.date_joined_school || '',
    photo: null, // Start null, only holds new file
    _method: 'PATCH', // for Laravel method spoofing (matches route)
});

// --- Subject Multi-Select Logic ---
const subjectSearch = ref('');
const showSubjectDropdown = ref(false);
const subjectInputRef = ref(null);
const subjectsContainer = ref(null);

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
});

const handleClickOutside = (event) => {
    if (subjectsContainer.value && !subjectsContainer.value.contains(event.target)) {
        showSubjectDropdown.value = false;
    }
};

// Auto-open dropdown when typing
watch(subjectSearch, (val) => {
    if (val && val.length > 0) {
        showSubjectDropdown.value = true;
    }
});

const filteredSubjects = computed(() => {
    if (!subjectSearch.value) return props.existingSubjects;
    return props.existingSubjects.filter(
        s => s.toLowerCase().includes(subjectSearch.value.toLowerCase()) && !form.subject.includes(s)
    );
});

const addSubject = (sub) => {
    if (!form.subject.includes(sub)) {
        form.subject.push(sub);
    }
    subjectSearch.value = '';
    showSubjectDropdown.value = false;
    
    // Maintain focus for continuous typing
    nextTick(() => {
        subjectInputRef.value?.focus();
    });
};

const removeSubject = (sub) => {
    form.subject = form.subject.filter(s => s !== sub);
};

const handleSubjectKeydown = (e) => {
    if (e.key === 'Enter' || e.key === ',') {
        e.preventDefault();
        if (subjectSearch.value.trim()) {
            addSubject(subjectSearch.value.trim());
        }
    } else if (e.key === 'Backspace' && !subjectSearch.value && form.subject.length > 0) {
        // Remove last tag if input is empty
        form.subject.pop();
    }
};

// --- Service Grade Logic (Dropdown + Custom) ---
const localGrade = ref(props.teacher.service_grade || 'Class 3-I');
const isCustomGrade = ref(false);

// Check if initial value is not in existing list
onMounted(() => {
    if (!props.existingGrades.includes(localGrade.value)) {
           // It's already custom, so we keep it as is, but logic handles it via form bind
    }
});

watch(localGrade, (val) => {
    if (val === '__NEW__') {
        isCustomGrade.value = true;
        form.service_grade = '';
    } else {
        isCustomGrade.value = false;
        form.service_grade = val;
    }
});

// Set initial photo preview from server
const photoPreview = ref(props.teacher.photo_path ? `/${props.teacher.photo_path}` : null);

// Smart Logic: Title formatting
watch(() => form.full_name, (val) => {
    if (val) {
        form.full_name = val.replace(/\w\S*/g, (txt) => txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase());
    }
});

// Smart Logic: Phone masking
watch(() => form.phone, (val) => {
    if (val) {
        form.phone = val.replace(/[^0-9]/g, '').substring(0, 10);
    }
});

const onFileChange = (e) => {
    const file = e.target.files[0];
    form.photo = file;
    if (file) {
        photoPreview.value = URL.createObjectURL(file);
    }
};

const submit = () => {
    form.post(route('teachers.update', props.teacher.id), {
        forceFormData: true,
        onError: () => {
            nextTick(() => {
                const firstError = document.querySelector('.input-error-msg');
                if (firstError) {
                    firstError.parentElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    const input = firstError.parentElement.querySelector('input, select, textarea');
                    if (input) input.focus();
                }
            });
        }
    });
};

const destroy = () => {
    if (confirm('Are you sure you want to remove this teacher record? This action cannot be undone.')) {
        router.delete(route('teachers.destroy', props.teacher.id));
    }
};
</script>

<template>
    <Head title="Edit Staff Details" />

    <AuthenticatedLayout>
        <template #header>
            Edit Staff Details
        </template>

        <div class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-2xl sm:rounded-2xl border border-gray-100 relative">
                <div class="absolute top-0 left-0 w-full h-1.5 bg-gradient-to-r from-[#2c5f2d] to-green-600"></div>

                <form @submit.prevent="submit" class="p-8">
                    
                    <div class="mb-10 text-center relative">
                        <div class="absolute right-0 top-0">
                             <button @click.prevent="destroy" type="button" class="text-red-500 hover:text-red-700 font-bold text-sm flex items-center gap-1 transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                  <path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd" />
                                </svg>
                                Delete Record
                             </button>
                        </div>
                        <h1 class="text-3xl font-extrabold text-gray-900 tracking-tight">Edit Teacher Details</h1>
                        <p class="text-gray-500 mt-2 max-w-2xl mx-auto">Update the official registration details below.</p>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-10">
                        
                        <!-- Col 1: Photo Uploader -->
                        <div class="lg:col-span-3 flex flex-col items-center space-y-4">
                            <div class="relative group cursor-pointer w-48 h-48">
                                <div class="w-48 h-48 rounded-full border-4 border-white shadow-xl overflow-hidden bg-gray-100 flex items-center justify-center relative z-10">
                                    <img v-if="photoPreview" :src="photoPreview" class="h-full w-full object-cover" />
                                    <div v-else class="text-center p-4">
                                        <svg class="h-16 w-16 mx-auto text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                                        <span class="text-xs text-gray-400 block mt-2">Upload Photo</span>
                                    </div>
                                </div>
                                <div class="absolute inset-0 rounded-full bg-black/50 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity z-20 text-white font-bold text-sm">
                                    Change Image
                                </div>
                                <input type="file" @change="onFileChange" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-30" accept="image/*" />
                            </div>
                            <p class="text-xs text-gray-400 text-center">Professional headshot recommended.<br>Max 2MB.</p>
                            <p v-if="form.errors.photo" class="text-red-500 text-xs font-bold input-error-msg">{{ form.errors.photo }}</p>
                        </div>

                        <!-- Col 2: The Main Form -->
                        <div class="lg:col-span-9 space-y-10">
                            
                            <!-- Section 1: Personal Details -->
                            <section>
                                <div class="flex items-center mb-6">
                                    <div class="bg-blue-50 text-blue-700 rounded-full h-8 w-8 flex items-center justify-center font-bold text-sm mr-3 border border-blue-100">01</div>
                                    <h3 class="text-lg font-bold text-gray-800">Personal Information</h3>
                                    <div class="flex-grow ml-4 h-px bg-gray-100"></div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-6 gap-6">
                                    <div class="md:col-span-1 relative">
                                        <select v-model="form.title" id="title" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:border-[#2c5f2d] focus:ring-0 placeholder-transparent pt-4 bg-transparent z-10">
                                            <option value="Mr.">Mr.</option>
                                            <option value="Mrs.">Mrs.</option>
                                            <option value="Ms.">Ms.</option>
                                            <option value="Rev.">Rev.</option>
                                        </select>
                                        <label for="title" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Title</label>
                                        <p v-if="form.errors.title" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.title }}</p>
                                    </div>

                                    <div class="md:col-span-3 relative">
                                        <input v-model="form.full_name" type="text" id="full_name" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="Full Name" />
                                        <label for="full_name" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Full Name (Surname with Initials)</label>
                                        <p v-if="form.errors.full_name" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.full_name }}</p>
                                    </div>

                                    <div class="md:col-span-2 relative">
                                        <input v-model="form.nic" type="text" id="nic" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0 uppercase" placeholder="NIC" />
                                        <label for="nic" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">NIC Number</label>
                                        <p v-if="form.errors.nic" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.nic }}</p>
                                    </div>

                                    <div class="md:col-span-2 relative">
                                        <select v-model="form.gender" id="gender" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:border-[#2c5f2d] focus:ring-0 pt-4 bg-transparent">
                                            <option value="Male">Male</option>
                                            <option value="Female">Female</option>
                                        </select>
                                        <label for="gender" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-focus:text-[#2c5f2d]">Gender</label>
                                        <p v-if="form.errors.gender" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.gender }}</p>
                                    </div>

                                    <div class="md:col-span-2 relative">
                                        <input v-model="form.dob" type="date" id="dob" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="DOB" />
                                        <label for="dob" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Date of Birth</label>
                                        <p v-if="form.errors.dob" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.dob }}</p>
                                    </div>

                                    <div class="md:col-span-2 relative">
                                        <input v-model="form.phone" type="tel" id="phone" maxlength="10" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="Phone" />
                                        <label for="phone" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Mobile Number</label>
                                        <p v-if="form.errors.phone" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.phone }}</p>
                                    </div>

                                    <div class="md:col-span-6 relative">
                                        <textarea v-model="form.address" id="address" rows="2" class="peer w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0 pt-6" placeholder="Address"></textarea>
                                        <label for="address" class="absolute left-3 top-2 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-2 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Residential Address</label>
                                        <p v-if="form.errors.address" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.address }}</p>
                                    </div>
                                </div>
                            </section>

                            <!-- Section 2: Service Details -->
                            <section>
                                <div class="flex items-center mb-6">
                                    <div class="bg-purple-50 text-purple-700 rounded-full h-8 w-8 flex items-center justify-center font-bold text-sm mr-3 border border-purple-100">02</div>
                                    <h3 class="text-lg font-bold text-gray-800">Official Service Details</h3>
                                    <div class="flex-grow ml-4 h-px bg-gray-100"></div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-6 gap-6">


                                    <div class="md:col-span-2 relative">
                                        <input v-model="form.emp_number" type="text" id="emp_number" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="Emp No" />
                                        <label for="emp_number" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Emp Number (Official)</label>
                                        <p v-if="form.errors.emp_number" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.emp_number }}</p>
                                    </div>

                                    <div class="md:col-span-2 relative">
                                        <input v-model="form.epf_no" type="text" id="epf_no" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="EPF" />
                                        <label for="epf_no" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">EPF Number</label>
                                        <p v-if="form.errors.epf_no" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.epf_no }}</p>
                                    </div>

                                    <div class="md:col-span-2 relative">
                                        <input v-model="form.teacher_reg_no" type="text" id="teacher_reg_no" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="Reg No" />
                                        <label for="teacher_reg_no" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Teacher Registration Number</label>
                                        <p v-if="form.errors.teacher_reg_no" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.teacher_reg_no }}</p>
                                    </div>

                                    <div class="md:col-span-2 relative">
                                        <input v-model="form.salary_increment_date" type="date" id="salary_increment_date" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="Increment Date" />
                                        <label for="salary_increment_date" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Salary Increment Date</label>
                                        <p v-if="form.errors.salary_increment_date" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.salary_increment_date }}</p>
                                    </div>

                                    <div class="md:col-span-3 relative">
                                        <select v-model="form.designation" id="designation" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:border-[#2c5f2d] focus:ring-0 pt-4 bg-transparent">
                                            <option value="Principal">Principal</option>
                                            <option value="Vice Principal">Vice Principal</option>
                                            <option value="Sectional Head">Sectional Head</option>
                                            <option value="Teacher">Teacher</option>
                                            <option value="Non-Academic">Non-Academic</option>
                                        </select>
                                        <label for="designation" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-focus:text-[#2c5f2d]">Designation</label>
                                        <p v-if="form.errors.designation" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.designation }}</p>
                                    </div>

                                    <!-- Service Grade -->
                                    <div class="md:col-span-3 relative space-y-2">
                                        <div class="relative">
                                            <select v-model="localGrade" id="service_grade" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 focus:outline-none focus:border-[#2c5f2d] focus:ring-0 pt-4 bg-transparent">
                                                <option v-for="grade in existingGrades" :key="grade" :value="grade">{{ grade }}</option>
                                                <option value="__NEW__" class="font-bold text-[#2c5f2d]">+ Add New Grade...</option>
                                            </select>
                                            <label for="service_grade" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-focus:text-[#2c5f2d]">Service Grade</label>
                                        </div>
                                        
                                        <!-- Custom Input Slide Down -->
                                        <div v-if="isCustomGrade" class="relative animate-fade-in-down">
                                            <input v-model="form.service_grade" type="text" class="h-10 w-full border-b-2 border-[#2c5f2d] bg-green-50/50 px-3 focus:outline-none placeholder-green-700/50 text-[#2c5f2d] font-medium" placeholder="Type new service grade..." autofocus />
                                        </div>
                                        <p v-if="form.errors.service_grade" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.service_grade }}</p>
                                    </div>

                                    <!-- Multi-Select Subjects -->
                                    <div class="md:col-span-6 relative space-y-2">
                                        <div class="relative">
                                            <div ref="subjectsContainer" class="min-h-[3.5rem] w-full border border-gray-300 rounded-xl bg-white flex flex-wrap items-center gap-2 px-2 py-2 focus-within:ring-0 focus-within:border-[#2c5f2d]">
                                                <!-- Tags -->
                                                <span v-for="sub in form.subject" :key="sub" class="bg-[#2c5f2d] text-white px-3 py-1 rounded-full text-sm font-medium flex items-center shadow-sm">
                                                    {{ sub }}
                                                    <button @click.stop="removeSubject(sub)" class="ml-2 hover:text-red-200 focus:outline-none">
                                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                    </button>
                                                </span>
                                                <!-- Input -->
                                                <input
                                                    ref="subjectInputRef"
                                                    v-model="subjectSearch"
                                                    @keydown="handleSubjectKeydown"
                                                    @click="showSubjectDropdown = true"
                                                    type="text"
                                                    class="flex-1 bg-transparent border-none focus:ring-0 p-1 text-gray-700 placeholder-gray-400 min-w-[150px]"
                                                    placeholder="Type or select subjects..."
                                                />
                                            </div>
                                            <label class="absolute left-3 -top-2.5 bg-white px-1 text-xs text-[#2c5f2d] font-medium">Teaching Subjects</label>
                                            
                                            <!-- Dropdown -->
                                            <div v-if="showSubjectDropdown && filteredSubjects.length > 0" class="absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-xl max-h-60 overflow-y-auto">
                                                <div 
                                                    v-for="sub in filteredSubjects" 
                                                    :key="sub" 
                                                    @click="addSubject(sub)"
                                                    class="px-4 py-2 hover:bg-green-50 cursor-pointer text-gray-700 transition-colors"
                                                >
                                                    {{ sub }}
                                                </div>
                                            </div>
                                        </div>
                                        <p class="text-xs text-gray-400">Press Enter or Comma to add custom subjects.</p>
                                        <p v-if="form.errors.subject" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.subject }}</p>
                                    </div>
                                </div>
                            </section>

                            <section>
                                <div class="flex items-center mb-6">
                                    <div class="bg-green-50 text-[#2c5f2d] rounded-full h-8 w-8 flex items-center justify-center font-bold text-sm mr-3 border border-green-100">03</div>
                                    <h3 class="text-lg font-bold text-gray-800">Timeline</h3>
                                    <div class="flex-grow ml-4 h-px bg-gray-100"></div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div class="relative">
                                        <input v-model="form.appointment_date" type="date" id="appointment_date" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="Appt Date" />
                                        <label for="appointment_date" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">First Appointment Date</label>
                                        <p v-if="form.errors.appointment_date" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.appointment_date }}</p>
                                    </div>

                                    <div class="relative">
                                        <input v-model="form.date_joined_school" type="date" id="date_joined_school" class="peer h-14 w-full border-gray-300 rounded-xl text-gray-900 placeholder-transparent focus:outline-none focus:border-[#2c5f2d] focus:ring-0" placeholder="Joined School" />
                                        <label for="date_joined_school" class="absolute left-3 top-1 text-xs text-gray-500 transition-all peer-placeholder-shown:text-base peer-placeholder-shown:text-gray-400 peer-placeholder-shown:top-4 peer-focus:top-1 peer-focus:text-xs peer-focus:text-[#2c5f2d]">Date Joined Present School</label>
                                        <p v-if="form.errors.date_joined_school" class="text-red-500 text-xs mt-1 absolute -bottom-5 input-error-msg">{{ form.errors.date_joined_school }}</p>
                                    </div>
                                </div>
                            </section>

                            <div class="pt-6 border-t border-gray-100 flex items-center justify-end gap-4">
                                <Link :href="route('teachers.index')" class="px-6 py-3 bg-white border border-gray-300 text-gray-700 font-bold rounded-xl hover:bg-gray-50 transition-all">
                                    Cancel
                                </Link>
                                <button type="submit" :disabled="form.processing" class="px-8 py-3 bg-[#2c5f2d] text-white font-bold rounded-xl shadow-lg hover:shadow-xl hover:bg-[#1e4420] transition-all transform hover:-translate-y-0.5 disabled:opacity-50 disabled:cursor-not-allowed">
                                    {{ form.processing ? 'Updating...' : 'Update Staff Details' }}
                                </button>
                            </div>

                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style>
@keyframes fadeInDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
.animate-fade-in-down {
    animation: fadeInDown 0.3s ease-out forwards;
}
</style>
