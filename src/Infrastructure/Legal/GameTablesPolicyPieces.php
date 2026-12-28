<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\DTOs\PolicyListItemDTO;
use App\Application\Legal\DTOs\PolicyUseDTO;
use App\Domain\Legal\Enums\PolicyListSlot;
use App\Domain\PersonalData\PersonalDataLegalBasis;

/**
 * What the privacy policy says about tables and campaigns (game-tables#433). In Spanish and written here, as the policy is
 * only put together in Spanish. It has no dependencies: the core also asks for it while the module is off.
 *
 * Whoever changes what is kept, who sees it, a period or what an erasure leaves goes over these texts too.
 */
final class GameTablesPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function uses(): array
    {
        return [
            new PolicyUseDTO(
                key: 'game-tables.directors',
                title: 'Mesas de juego y campañas',
                data: 'El nombre, los apellidos, el correo, el teléfono, el título con el que aparece y las notas de quien dirige una mesa o una campaña, para mostrar quién dirige y avisarle de lo que pasa en ella. Si no tiene cuenta, puede dárnoslos quien crea la mesa. Si juega en una campaña, guardamos que está en ella. Si pide unirse, guardamos su solicitud, el mensaje que escriba y la respuesta, para que la dirección decida. Si alguien le invita a una campaña por correo, guardamos su correo y el nombre de quien le invita, para enviarle la invitación. La invitación caduca a los 14 días y entonces se borra con su correo, y si la acepta o la rechaza, se borra al instante. Su correo sigue en el registro de los correos que enviamos durante {{plazo_correos}}. Para no enviarle invitaciones sin límite, guardamos 30 días una huella de su correo que por sí sola no permite recuperarlo. Si crea o propone una mesa o una campaña con su cuenta, guardamos sus textos y las notas de la revisión. Si la asociación indica un correo para recibir los avisos de una mesa, guardamos también ese correo.',
                legalBasis: 'Ejecución del servicio que usted solicita (art. 6.1.b RGPD) para quien crea, propone o dirige con su cuenta, y para quien juega en una campaña o pide unirse. Interés legítimo de la asociación en mostrar quién dirige y en avisar de lo que pasa en cada mesa o campaña (art. 6.1.f RGPD) para quien dirige sin tener cuenta y para el correo que recibe los avisos de una mesa. Las invitaciones por correo se envían por el interés legítimo de la asociación en que las personas que lo piden puedan invitar a otras (art. 6.1.f RGPD). Quien apunta o invita a otra persona debe tener su permiso.',
                legalBases: [PersonalDataLegalBasis::Contract, PersonalDataLegalBasis::LegitimateInterests],
                mandatory: 'No. Si no quiere, no dirige ni acepta la invitación. Si alguien le ha apuntado sin su permiso, escriba a la asociación y quitaremos sus datos.',
                retention: 'Los datos de quien dirige sin tener cuenta siguen lo indicado para las personas invitadas en el apartado {{apartado_plazos}}, desde que termina lo último que dirige. Una campaña sin cerrar se considera terminada un año después de su última actividad. Los de quien tiene cuenta, las campañas en las que juega y sus solicitudes se conservan mientras exista la cuenta. Al anonimizar la cuenta se borran los datos de quien dirige, el mensaje y la respuesta de sus solicitudes, las notas de la revisión y, en lo que creó o dirigía sin nadie más, el enlace para jugar en línea y la información para los inscritos. También se borra lo que propuso y no se llegó a publicar, salvo que ya tenga inscritos o mesas, o lo dirija también otra persona con cuenta. El resto de sus textos sigue en la web. El correo para los avisos de una mesa se guarda mientras la mesa lo tenga indicado o hasta que pida que se quite.',
                order: 10,
            ),
            new PolicyUseDTO(
                key: 'game-tables.history',
                title: 'Historial de inscripciones en mesas',
                data: 'Los cambios de cada inscripción en una mesa, quién los hizo, el motivo si lo hay y el nombre de quien se inscribió sin cuenta, para poder revisar qué pasó.',
                legalBasis: 'Interés legítimo en el control de los cambios (art. 6.1.f RGPD).',
                legalBases: [PersonalDataLegalBasis::LegitimateInterests],
                mandatory: 'No. Solo existe si alguien se inscribe en una mesa.',
                retention: 'Se borra 12 meses después de la mesa. Si antes se borran los datos de la persona inscrita, el historial pierde su nombre y el motivo.',
                order: 20,
            ),
        ];
    }

    public function retention(): array
    {
        return [
            new PolicyLineDTO('<strong>Conversaciones de mensajes privados sobre una solicitud para unirse a una campaña:</strong> Se borran 180 días después de cerrarse.'),
        ];
    }

    public function recipients(): array
    {
        return [
            new PolicyLineDTO('Cualquier persona, que puede ver su nombre público si dirige una mesa o una campaña, salvo que elija no mostrarlo. Si dirige sin tener cuenta, puede ver el nombre que nos dieron, salvo que se indicara no mostrarlo.', order: 1),
            new PolicyLineDTO('Quien dirige la mesa en la que se inscribe y quien recibe sus avisos, que ven su nombre público, si se inscribe como jugador o como espectador y el estado de su inscripción. Si se inscribió sin cuenta, ven el nombre que dio.', order: 2),
            new PolicyLineDTO('Quienes dirigen una campaña, que ven el nombre público de quien juega en ella y de quien pide unirse, con su mensaje y la conversación sobre su solicitud, y a qué correos se ha enviado una invitación.', order: 3),
            new PolicyLineDTO('Quien recibe una invitación suya a una campaña y quienes la dirigen, que ven su nombre público, salvo que figure entre quienes la dirigen y haya elegido no mostrarlo.', order: 4),
        ];
    }

    public function leaving(): array
    {
        return [
            new PolicyLineDTO('Al darse de baja, también sale de las campañas que no han terminado y se retira su solicitud pendiente, y recuperar la cuenta no las devuelve.'),
        ];
    }

    public function listItems(): array
    {
        return [
            new PolicyListItemDTO(PolicyListSlot::Places, 'mesas'),
            new PolicyListItemDTO(PolicyListSlot::Participation, 'mesas'),
            new PolicyListItemDTO(PolicyListSlot::GuestOrigins, 'se inscriben en una actividad'),
            new PolicyListItemDTO(PolicyListSlot::Notes, 'sus inscripciones'),
            new PolicyListItemDTO(PolicyListSlot::OwnRecords, 'inscripciones'),
            new PolicyListItemDTO(PolicyListSlot::MandatoryNotices, 'inscripciones'),
            new PolicyListItemDTO(PolicyListSlot::DuplicateGuardEnds, 'termina la mesa'),
        ];
    }
}
