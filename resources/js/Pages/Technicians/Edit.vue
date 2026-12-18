<script setup>
import { ref, computed } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { ElMessage } from 'element-plus';
import { Back } from '@element-plus/icons-vue';
import TechnicianForm from './Partials/TechnicianForm.vue'; // Nuevo componente

const props = defineProps({
    technician: Object,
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
    },
    currentShiftId: {
        type: Number,
        default: null
    }
});

const formRef = ref();

// Lógica de Previsualización de Foto:
const photoPreview = ref(
    props.technician.user.profile_photo_path 
        ? props.technician.user.profile_photo_url 
        : null
);

// El perfil de nómina llega cargado dentro de la relación del usuario.
const profile = props.technician.user?.payroll_profile || {};

const toNumber = (value) => {
    if (value === null || value === undefined || value === '') return null;
    const parsed = Number(value);
    return Number.isNaN(parsed) ? null : parsed;
};

// Inicializar form con datos existentes
const form = useForm({
    _method: 'PUT', // Truco para enviar archivos en update
    // Datos User
    name: props.technician.user.name,
    email: props.technician.user.email || '',
    password: '',
    roles: props.technician.is_internal
        ? (props.technician.user.roles || []).map(role => role.name)
        : [],
    photo: null, 
    remove_photo: false,
    
    // Datos Técnico
    phone: props.technician.phone || '', 
    secondary_phone: props.technician.secondary_phone || '',
    is_internal: Boolean(props.technician.is_internal),
    is_cmi: Boolean(props.technician.user?.is_cmi),
    status: props.technician.status, 
    
    // Geolocalización
    state: props.technician.state || '',
    city: props.technician.city || '',
    colony: props.technician.colony || '',
    zip_code: props.technician.zip_code || '',
    coverage_radius_km: props.technician.coverage_radius_km || 10,
    
    // Especialidades
    specialties: props.technician.specialties || [],
    level: props.technician.level || 'Encargado',

    // Fiscal
    legal_name: props.technician.legal_name || '',
    rfc: props.technician.rfc || '',
    
    // Bancario
    bank_name: props.technician.bank_name || '',
    bank_account: props.technician.bank_account || '',
    clabe: props.technician.clabe || '',
    
    // Interno
    internal_notes: props.technician.internal_notes || '',
    rating_avg: Number(props.technician.rating_avg) || 0,

    // Nómina y asistencia (opcional, según permisos)
    employee_number: profile.employee_number || '',
    hire_date: profile.hire_date ? String(profile.hire_date).substring(0, 10) : null,
    is_payroll_subject: Boolean(profile.is_payroll_subject),
    daily_salary: toNumber(profile.daily_salary),
    is_attendance_subject: Boolean(profile.is_attendance_subject),
    can_remote_attendance: Boolean(profile.can_remote_attendance),
    shift_id: props.currentShiftId ?? null,

    // Archivos 
    tax_file: null,
});

// Igualmente relajamos las reglas, dejando obligatorios solo Nombre, Teléfono y el Estatus.
const rules = computed(() => ({
    name: [{ required: true, message: 'El nombre es obligatorio', trigger: 'blur' }],
    email: [
        ...(form.is_internal ? [{ required: true, message: 'El correo es obligatorio para técnicos internos', trigger: 'blur' }] : []),
        { type: 'email', message: 'Formato de correo inválido', trigger: 'blur' }
    ],
    password: form.is_internal
        ? [
            ...(! props.technician.is_internal
                ? [{ required: true, message: 'La contraseña es obligatoria al convertirlo en técnico interno', trigger: 'blur' }]
                : []),
            { min: 8, message: 'La contraseña debe tener al menos 8 caracteres', trigger: 'blur' },
        ]
        : [],
    roles: form.is_internal
        ? [{ required: true, message: 'Debes asignar al menos un rol', trigger: 'change' }]
        : [],
    phone: [{ required: true, message: 'Teléfono principal requerido', trigger: 'blur' }],
    status: [{ required: true, message: 'El estatus es requerido', trigger: 'change' }],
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
            form.post(route('technicians.update', props.technician.id), {
                forceFormData: true, 
                onFinish: () => form.reset('password'),
                onSuccess: () => {
                    ElMessage.success('Perfil actualizado exitosamente');
                },
                onError: (errors) => {
                    ElMessage.error('Error al actualizar. Revisa los campos.');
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
    <AppLayout title="Editar técnico">
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-gray-800 dark:text-white leading-tight">
                        Editar técnico
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">Actualiza la información operativa y administrativa.</p>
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
                    :is-edit="true"
                    :technician="technician"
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
                            Actualizar perfil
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