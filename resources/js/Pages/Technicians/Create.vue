<script setup>
import { ref, computed } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { ElMessage } from 'element-plus';
import { Back } from '@element-plus/icons-vue';
import TechnicianForm from './Partials/TechnicianForm.vue'; // Nuevo componente

const props = defineProps({
    availableSpecialties: {
        type: Array,
        default: () => []
    },
    roles: {
        type: Array,
        default: () => []
    },
    shifts: {
        type: Array,
        default: () => []
    }
});

const formRef = ref();
const photoPreview = ref(null);

const form = useForm({
    // Datos User
    name: '',
    email: '',
    password: '',
    roles: [],
    phone: '',
    photo: null, 
    remove_photo: false,
    
    // Datos Técnico
    secondary_phone: '',
    is_internal: false,
    is_cmi: false,
    
    // Geolocalización
    state: '',
    city: '',
    colony: '',
    zip_code: '',
    coverage_radius_km: 10,
    
    // Especialidades
    specialties: [],
    level: 'Encargado',

    // Fiscal
    legal_name: '',
    rfc: '',
    
    // Bancario
    bank_name: '',
    bank_account: '',
    clabe: '',
    
    // Interno
    internal_notes: '',
    rating_avg: 0,

    // Nómina y asistencia (opcional, según permisos)
    employee_number: '',
    hire_date: null,
    is_payroll_subject: false,
    daily_salary: null,
    is_attendance_subject: false,
    can_remote_attendance: false,
    shift_id: null,

    // Archivos
    tax_file: null,
});

// Dejamos requeridos SOLAMENTE Nombre y Teléfono para permitir creación rápida
const rules = computed(() => ({
    name: [{ required: true, message: 'El nombre es obligatorio', trigger: 'blur' }],
    email: [
        ...(form.is_internal ? [{ required: true, message: 'El correo es obligatorio para técnicos internos', trigger: 'blur' }] : []),
        { type: 'email', message: 'Formato de correo inválido', trigger: 'blur' }
    ],
    password: form.is_internal
        ? [
            { required: true, message: 'La contraseña es obligatoria para técnicos internos', trigger: 'blur' },
            { min: 8, message: 'La contraseña debe tener al menos 8 caracteres', trigger: 'blur' },
        ]
        : [],
    roles: form.is_internal
        ? [{ required: true, message: 'Debes asignar al menos un rol', trigger: 'change' }]
        : [],
    phone: [{ required: true, message: 'Teléfono principal requerido', trigger: 'blur' }],
    employee_number: form.is_internal
        ? [{ required: true, message: 'El número de empleado es obligatorio', trigger: 'blur' }]
        : [],
    shift_id: [
        {
            validator: (rule, value, callback) => {
                if (form.is_payroll_subject && ! value) {
                    callback(new Error('Selecciona un horario para el técnico sujeto a nómina.'));
                } else {
                    callback();
                }
            },
            trigger: 'change',
        },
    ],
}));

const handlePhotoChange = (file) => {
    form.photo = file;
    form.remove_photo = false;
    photoPreview.value = URL.createObjectURL(file);
};

const handlePhotoRemove = () => {
    form.photo = null;
    form.remove_photo = true;
    photoPreview.value = null;
};

const handleTaxFileChange = (file) => {
    const isLt5M = file.size / 1024 / 1024 < 5;
    if (!isLt5M) {
        ElMessage.error('El archivo no debe exceder los 5MB');
        return false;
    }
    form.tax_file = file.raw;
};

const handleTaxFileRemove = () => {
    form.tax_file = null;
};

const submit = () => {
    if (!formRef.value) return;
    
    formRef.value.validate((valid) => {
        if (valid) {
            form.post(route('technicians.store'), {
                forceFormData: true, // <-- CORRECCIÓN: Obliga a Inertia a enviar los archivos
                onFinish: () => form.reset('password'),
                onSuccess: () => {
                    ElMessage.success('Técnico registrado exitosamente');
                },
                onError: (errors) => {
                    ElMessage.error('Error al registrar. Revisa los campos marcados.');
                    console.error(errors);
                }
            });
        } else {
            ElMessage.warning('Completa los campos obligatorios');
            return false;
        }
    });
};
</script>

<template>
    <AppLayout title="Nuevo técnico">
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-gray-800 dark:text-white leading-tight">
                        Alta de técnico
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">Registra un nuevo proveedor de servicios operativos.</p>
                </div>
                <Link :href="route('technicians.index')">
                    <el-button :icon="Back" circle plain />
                </Link>
            </div>
        </template>

        <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
            <el-form 
                ref="formRef"
                :model="form" 
                :rules="rules" 
                label-position="top"
                require-asterisk-position="right"
                size="large"
                @submit.prevent="submit"
            >
                <TechnicianForm 
                    :form="form"
                    :photo-preview="photoPreview"
                    :is-edit="false"
                    :available-specialties="availableSpecialties"
                    :roles="roles"
                    :shifts="shifts"
                    @photo-change="handlePhotoChange"
                    @photo-remove="handlePhotoRemove"
                    @tax-file-change="handleTaxFileChange"
                    @tax-file-remove="handleTaxFileRemove"
                >
                    <template #actions>
                        <el-button 
                            type="primary" 
                            native-type="submit" 
                            class="w-full !font-bold !h-12 !text-lg" 
                            color="#f26c17"
                            :loading="form.processing"
                        >
                            Registrar técnico
                        </el-button>
                        <div class="text-center mt-3">
                            <Link :href="route('technicians.index')" class="text-sm text-gray-500 hover:text-primary">
                                Cancelar
                            </Link>
                        </div>
                    </template>
                </TechnicianForm>
            </el-form>
        </div>
    </AppLayout>
</template>